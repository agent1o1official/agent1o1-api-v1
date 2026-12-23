<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Ai\PlatformKeyUsage;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Show what a change to a workspace's key policy would do before it is saved: models that would stop working, models losing the platform as a backup, and personal keys that would be ignored. Removing a key is shown the same way.
 */
final readonly class AiKeyPolicyImpact
{
    public function __construct(
        private AiProviderSettings $settings,
    ) {}

    /**
     * Preview the change.
     *
     * @return array{unavailable_models: list<array{id: string, display_name: string}>, models_losing_backup: list<array{id: string, display_name: string}>, ignored_personal_keys: int}
     */
    public function preview(Workspace $workspace, PlatformKeyUsage $usage, bool $allowPersonalKeys): array
    {
        $current = WorkspaceAiKeyPolicy::forWorkspace($workspace->id);
        $ownKeyProviders = Cast::strings(AiProviderCredential::query()
            ->where('workspace_id', $workspace->id)
            ->where('scope', ConnectorCredentialScope::Team)
            ->where('validation_status', '!=', AiProviderCredentialStatus::Invalid)
            ->whereIn('execution_provider', $this->settings->enabledProviders())
            ->distinct()
            ->pluck('execution_provider')
            ->all());
        $unavailable = [];
        $losingBackup = [];

        foreach ($this->catalog() as $entry) {
            $providers = $entry->routes->map(fn (ModelRoute $route): string => $route->execution_provider)->all();
            $covered = array_intersect($providers, $ownKeyProviders) !== [];
            $platform = array_filter($providers, ModelCatalogResolver::providerIsConfigured(...)) !== [];
            $summary = ['id' => $entry->id, 'display_name' => $entry->display_name];

            if (! $covered && $platform && $current->platform_usage !== PlatformKeyUsage::Never && $usage === PlatformKeyUsage::Never) {
                $unavailable[] = $summary;
            }

            if ($covered && $platform && $current->platform_usage === PlatformKeyUsage::Fallback && $usage !== PlatformKeyUsage::Fallback) {
                $losingBackup[] = $summary;
            }
        }

        return [
            'unavailable_models' => $unavailable,
            'models_losing_backup' => $losingBackup,
            'ignored_personal_keys' => $current->allow_personal_keys && ! $allowPersonalKeys
                ? AiProviderCredential::query()->where('workspace_id', $workspace->id)->where('scope', ConnectorCredentialScope::Personal)->count()
                : 0,
        ];
    }

    /**
     * Preview removing a key: the key that takes over, else the models that stop working and the ones that go back to the platform's keys and credits.
     *
     * @return array{replacement: ?array{id: string, name: ?string, key_hint: ?string, scope: string}, unavailable_models: list<array{id: string, display_name: string}>, models_on_platform: list<array{id: string, display_name: string}>}
     */
    public function removing(AiProviderCredential $credential): array
    {
        $policy = WorkspaceAiKeyPolicy::forWorkspace($credential->workspace_id);
        $isPersonal = $credential->scope === ConnectorCredentialScope::Personal;
        $nothing = ['replacement' => null, 'unavailable_models' => [], 'models_on_platform' => []];

        if (! $credential->isValid() || ! $this->settings->byokEnabled($credential->execution_provider) || ($isPersonal && ! $policy->allow_personal_keys)) {
            return $nothing;
        }

        $others = AiProviderCredential::query()
            ->where('workspace_id', $credential->workspace_id)
            ->whereKeyNot($credential->id)
            ->where('validation_status', AiProviderCredentialStatus::Valid)
            ->whereIn('execution_provider', $this->settings->enabledProviders())
            ->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
                ->when($isPersonal, fn (Builder $query): Builder => $query->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $credential->created_by))))
            ->oldest()
            ->get();

        $replacement = $others->where('execution_provider', $credential->execution_provider)
            ->sortBy(fn (AiProviderCredential $other): array => [$other->scope === ConnectorCredentialScope::Personal ? 0 : 1, $other->is_default ? 0 : 1])
            ->first();

        if ($replacement !== null) {
            return [...$nothing, 'replacement' => ['id' => $replacement->id, 'name' => $replacement->name, 'key_hint' => $replacement->key_hint, 'scope' => $replacement->scope->value]];
        }

        $covered = Cast::strings($others->pluck('execution_provider')->all());
        $strict = WorkspaceModelPreference::query()->where('workspace_id', $credential->workspace_id)->where('own_key_provider', $credential->execution_provider)->where('strict', true)->pluck('model_catalog_id')->all();
        $unavailable = [];
        $onPlatform = [];

        foreach ($this->catalog() as $entry) {
            $providers = $entry->routes->map(fn (ModelRoute $route): string => $route->execution_provider)->all();

            $onlyThisKey = in_array($entry->id, $strict, true);

            if (! in_array($credential->execution_provider, $providers, true) || (! $onlyThisKey && array_intersect($providers, $covered) !== [])) {
                continue;
            }

            $summary = ['id' => $entry->id, 'display_name' => $entry->display_name];

            if (! $onlyThisKey && $policy->platform_usage !== PlatformKeyUsage::Never && array_any($providers, fn (string $provider): bool => ModelCatalogResolver::providerIsConfigured($provider))) {
                $onPlatform[] = $summary;
            } else {
                $unavailable[] = $summary;
            }
        }

        return ['replacement' => null, 'unavailable_models' => $unavailable, 'models_on_platform' => $onPlatform];
    }

    /**
     * Get the public models that have an enabled route.
     *
     * @return Collection<int, ModelCatalog>
     */
    private function catalog(): Collection
    {
        return ModelCatalog::query()
            ->where('is_active', true)
            ->where('is_internal', false)
            ->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->filter(fn (ModelCatalog $entry): bool => $entry->routes->isNotEmpty())
            ->values();
    }
}
