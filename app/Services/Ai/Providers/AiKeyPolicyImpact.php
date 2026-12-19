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
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Show what a change to a workspace's key policy would do before it is saved: models that would stop working, models losing the platform as a backup, and personal keys that would be ignored.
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
