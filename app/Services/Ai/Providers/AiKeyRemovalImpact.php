<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Data\Ai\KeyRemoval;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Ai\PlatformKeyUsage;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelRoute;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Ai\WorkspaceModelPreference;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Catalog\OfferedModels;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Show what removing an AI provider key would do before it is removed. */
final readonly class AiKeyRemovalImpact
{
    public function __construct(
        private AiProviderSettings $settings,
        private OfferedModels $models,
    ) {}

    /** Preview it: another key takes over, or its models stop working or go back to the platform's keys and credits. */
    public function preview(AiProviderCredential $credential): KeyRemoval
    {
        $policy = WorkspaceAiKeyPolicy::forWorkspace($credential->workspace_id);

        if (! $this->isUsed($credential, $policy)) {
            return new KeyRemoval;
        }

        $others = $this->otherKeys($credential);
        $replacement = $this->replacement($credential, $others);

        if ($replacement instanceof AiProviderCredential) {
            return new KeyRemoval($replacement);
        }

        $covered = Cast::strings($others->pluck('execution_provider')->all());
        $onlyOnThisKey = $this->modelsOnlyOn($credential);
        $unavailable = [];
        $onPlatform = [];

        foreach ($this->models->all() as $model) {
            $providers = $model->routes->map(fn (ModelRoute $route): string => $route->execution_provider)->all();
            $isStrict = in_array($model->id, $onlyOnThisKey, true);

            if (! in_array($credential->execution_provider, $providers, true) || (! $isStrict && array_intersect($providers, $covered) !== [])) {
                continue;
            }

            if (! $isStrict && $policy->platform_usage !== PlatformKeyUsage::Never && array_any($providers, fn (string $provider): bool => ModelCatalogResolver::providerIsConfigured($provider))) {
                $onPlatform[] = $model;
            } else {
                $unavailable[] = $model;
            }
        }

        return new KeyRemoval(unavailableModels: $unavailable, modelsOnPlatform: $onPlatform);
    }

    /** Determine if calls run on the key today. */
    private function isUsed(AiProviderCredential $credential, WorkspaceAiKeyPolicy $policy): bool
    {
        return $credential->isValid()
            && $this->settings->byokEnabled($credential->execution_provider)
            && ($credential->scope !== ConnectorCredentialScope::Personal || $policy->allow_personal_keys);
    }

    /**
     * Get the working keys left without it: the team's, and for a personal key its owner's too.
     *
     * @return Collection<int, AiProviderCredential>
     */
    private function otherKeys(AiProviderCredential $credential): Collection
    {
        return AiProviderCredential::query()
            ->where('workspace_id', $credential->workspace_id)
            ->whereKeyNot($credential->id)
            ->where('validation_status', AiProviderCredentialStatus::Valid)
            ->whereIn('execution_provider', $this->settings->enabledProviders())
            ->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
                ->when($credential->scope === ConnectorCredentialScope::Personal, fn (Builder $query): Builder => $query->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $credential->created_by))))
            ->oldest()
            ->get();
    }

    /**
     * Get the key of the same provider that takes over: a personal one first, then the default.
     *
     * @param  Collection<int, AiProviderCredential>  $others
     */
    private function replacement(AiProviderCredential $credential, Collection $others): ?AiProviderCredential
    {
        return $others->where('execution_provider', $credential->execution_provider)
            ->sortBy(fn (AiProviderCredential $other): array => [$other->scope === ConnectorCredentialScope::Personal ? 0 : 1, $other->is_default ? 0 : 1])
            ->first();
    }

    /**
     * Get the ids of the models the workspace set to run only on its own key of this provider.
     *
     * @return list<string>
     */
    private function modelsOnlyOn(AiProviderCredential $credential): array
    {
        return Cast::strings(WorkspaceModelPreference::query()
            ->where('workspace_id', $credential->workspace_id)
            ->where('own_key_provider', $credential->execution_provider)
            ->where('strict', true)
            ->pluck('model_catalog_id')
            ->all());
    }
}
