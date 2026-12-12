<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Data\Ai\CredentialRef;
use App\Data\Ai\SeatContext;
use App\Data\Ai\SourcePreference;
use App\Enums\Ai\ModelSourceKind;
use App\Enums\Ai\ModelSourceUnavailable;
use App\Enums\Ai\PlatformKeyUsage;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Billing\Plan;
use App\Services\Ai\Providers\AiProviderSettings;
use App\Services\Ai\Routing\ProviderPauses;
use App\Services\Ai\Routing\SeatContextRepository;
use App\Services\Ai\Routing\SourceId;
use App\Services\Ai\Usage\CreditMeter;

/**
 * Describe catalogue models as one member of a workspace sees them in the model picker.
 *
 * Without a workspace it shows the platform's view: available where the
 * platform has a key, at the platform's price.
 */
final readonly class WorkspaceModelView
{
    /**
     * @param  list<string>  $ownKeyProviders  providers the member's calls have a working key for
     */
    private function __construct(
        private array $ownKeyProviders,
        private PlatformKeyUsage $platformUsage,
        private ?WorkspaceModelSettings $settings,
        private ?Plan $plan,
        private bool $limitedByPlan,
        private ?SeatContext $seat,
        private bool $canChooseSource,
    ) {}

    /** Get the view of a member, who may pick sources when they can update the workspace. */
    public static function forMember(string $workspaceId, string $userId, bool $canChooseSource = false): self
    {
        $seat = resolve(SeatContextRepository::class)->for($workspaceId, $userId);
        $providers = array_values(array_unique(array_map(fn (CredentialRef $credential): string => $credential->provider, $seat->candidates(resolve(AiProviderSettings::class)->enabledProviders(), personalCall: false))));

        return new self($providers, $seat->platformUsage, WorkspaceModelSettings::forWorkspace($workspaceId), resolve(WorkspaceModels::class)->planFor($workspaceId), true, $seat, $canChooseSource);
    }

    /** Get the platform's view. */
    public static function platform(): self
    {
        return new self([], PlatformKeyUsage::Fallback, null, null, false, null, false);
    }

    /**
     * Describe a model; its routes must be loaded with only the enabled ones.
     *
     * @return array<string, mixed>
     */
    public function describe(ModelCatalog $entry): array
    {
        $routes = $entry->routes;
        $covered = $routes->contains(fn (ModelRoute $route): bool => $this->ownsKeyFor($route));
        $platformAllowed = $this->platformAllowed($covered);
        $serving = $routes->first(fn (ModelRoute $route): bool => $this->ownsKeyFor($route) || ($platformAllowed && ModelCatalogResolver::providerIsConfigured($route->execution_provider)));
        $isAllowed = $this->settings?->allows($entry->id) ?? true;
        $models = resolve(WorkspaceModels::class);
        $requiredPlan = $models->requiredPlanFor($entry);
        $connectable = $this->connectable($routes);

        $reason = match (true) {
            ! $isAllowed => 'not_allowed',
            $serving === null && $this->platformUsage === PlatformKeyUsage::Never && $connectable !== [] => 'policy_needs_key',
            $serving === null && $connectable !== [] => 'needs_key',
            $serving === null => 'unavailable',
            $this->limitedByPlan && ! $models->planAllows($this->plan, $entry) => 'plan_required',
            default => null,
        };

        $sources = $this->sources($entry, $platformAllowed, $connectable);
        [$selected, $strict] = $this->selected($entry->id, $sources);
        $chosen = array_find($sources, fn (array $source): bool => $source['id'] === $selected && $source['is_available'] && $source['kind'] !== ModelSourceKind::Automatic->value);

        return [
            'is_available' => $reason === null,
            'unavailable_reason' => $reason,
            'connect_providers' => in_array($reason, ['needs_key', 'policy_needs_key'], true) ? $connectable : [],
            'own_key' => $serving !== null && $this->ownsKeyFor($serving) ? ['provider' => $serving->execution_provider, 'label' => resolve(AiProviderSettings::class)->label($serving->execution_provider)] : null,
            'is_allowed' => $isAllowed,
            'is_default' => $this->settings?->default_model_catalog_id === $entry->id,
            'credits_per_message' => $chosen !== null ? $chosen['credits_per_message'] : ($serving === null ? null : $this->credits($serving)),
            'required_plan' => $requiredPlan === null ? null : ['slug' => $requiredPlan->slug, 'name' => $requiredPlan->name],
            'sources' => $sources,
            'selected_source' => $selected,
            'strict' => $strict,
            'can_choose_source' => $this->canChooseSource && $this->seat instanceof SeatContext,
        ];
    }

    /**
     * List the sources a member can pick for a model: automatic, each selectable platform route, and their own keys.
     *
     * @param  list<array{key: string, label: string}>  $connectable
     *
     * @return list<array{id: string, kind: string, label: string, is_available: bool, unavailable_reason: ?string, credits_per_message: ?int}>
     */
    public function sources(ModelCatalog $entry, ?bool $platformAllowed = null, ?array $connectable = null): array
    {
        $routes = $entry->routes;
        $platformAllowed ??= $this->platformAllowed($routes->contains(fn (ModelRoute $route): bool => $this->ownsKeyFor($route)));
        $connectable ??= $this->connectable($routes);
        $meter = resolve(CreditMeter::class);
        $pauses = resolve(ProviderPauses::class);
        $priceGate = resolve(PriceGate::class);
        $sources = [['id' => SourceId::AUTOMATIC, 'kind' => ModelSourceKind::Automatic->value, 'label' => 'Automatic', 'is_available' => true, 'unavailable_reason' => null, 'credits_per_message' => null]];
        $labels = [];

        foreach ($routes as $route) {
            if (! $route->member_selectable || ! ModelCatalogResolver::providerIsConfigured($route->execution_provider, ignoringPause: true)) {
                continue;
            }

            $label = $route->member_label ?? (blank($entry->brand) ? 'Standard' : ucwords(str_replace(['-', '_'], ' ', $entry->brand)));

            if (isset($labels[$label])) {
                continue;
            }

            $labels[$label] = true;
            $unavailable = match (true) {
                ! $platformAllowed => ModelSourceUnavailable::PolicyNever,
                $pauses->isPaused($route->execution_provider) => ModelSourceUnavailable::Paused,
                ! $priceGate->allowsPlatformCall($route->execution_provider, $route->execution_model_id) => ModelSourceUnavailable::PriceUnverified,
                default => null,
            };

            $sources[] = ['id' => SourceId::forRoute($route->id), 'kind' => ModelSourceKind::Platform->value, 'label' => $label, 'is_available' => $unavailable === null, 'unavailable_reason' => $unavailable?->value, 'credits_per_message' => $meter->estimateMessage($route->execution_provider, $route->execution_model_id)];
        }

        if (! $this->seat instanceof SeatContext) {
            return $sources;
        }

        foreach ($connectable as $provider) {
            $route = $routes->first(fn (ModelRoute $route): bool => $route->execution_provider === $provider['key']);
            $owned = in_array($provider['key'], $this->ownKeyProviders, true);
            $sources[] = ['id' => SourceId::forOwnKey($provider['key']), 'kind' => ModelSourceKind::OwnKey->value, 'label' => "Your {$provider['label']} key", 'is_available' => $owned, 'unavailable_reason' => $owned ? null : ModelSourceUnavailable::NeedsKey->value, 'credits_per_message' => $meter->estimateMessage($provider['key'], $route?->execution_model_id, ownKey: true)];
        }

        return $sources;
    }

    /**
     * Get the model's providers workspaces may add a key for.
     *
     * @param  iterable<ModelRoute>  $routes
     *
     * @return list<array{key: string, label: string}>
     */
    private function connectable(iterable $routes): array
    {
        $settings = resolve(AiProviderSettings::class);
        $providers = [];

        foreach ($routes as $route) {
            if (! isset($providers[$route->execution_provider]) && $settings->byokEnabled($route->execution_provider)) {
                $providers[$route->execution_provider] = ['key' => $route->execution_provider, 'label' => $settings->label($route->execution_provider)];
            }
        }

        return array_values($providers);
    }

    /**
     * Get the selected source and whether it is strict; a preference for a source no longer offered reads as automatic.
     *
     * @param  list<array{id: string}>  $sources
     *
     * @return array{string, bool}
     */
    private function selected(string $catalogId, array $sources): array
    {
        $preference = $this->seat?->preferenceFor($catalogId);

        if (! $preference instanceof SourcePreference || $preference->isAutomatic()) {
            return [SourceId::AUTOMATIC, false];
        }

        $id = SourceId::forPreference($preference);

        return in_array($id, array_column($sources, 'id'), true) ? [$id, $preference->strict] : [SourceId::AUTOMATIC, false];
    }

    /** Determine whether the platform's keys may serve, by the key policy. */
    private function platformAllowed(bool $covered): bool
    {
        return match ($this->platformUsage) {
            PlatformKeyUsage::Fallback => true,
            PlatformKeyUsage::WhenNoKey => ! $covered,
            PlatformKeyUsage::Never => false,
        };
    }

    /** Estimate a typical message on the route that would serve. */
    private function credits(ModelRoute $serving): int
    {
        return resolve(CreditMeter::class)->estimateMessage($serving->execution_provider, $serving->execution_model_id, ownKey: $this->ownsKeyFor($serving));
    }

    /** Determine whether the member's calls have a key for a route's provider. */
    private function ownsKeyFor(ModelRoute $route): bool
    {
        return in_array($route->execution_provider, $this->ownKeyProviders, true);
    }
}
