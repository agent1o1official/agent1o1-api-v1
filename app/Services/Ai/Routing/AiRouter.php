<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Data\Ai\CredentialRef;
use App\Data\Ai\SeatContext;
use App\Data\Ai\SourcePreference;
use App\Enums\Ai\ModelSourceKind;
use App\Enums\Ai\ModelSourceUnavailable;
use App\Enums\Ai\PlatformKeyUsage;
use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Catalog\PriceGate;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Connect\AiProviderTokenRefresher;
use App\Services\Ai\Providers\AiProviderSettings;

/**
 * Decide where a model call runs, and give Laravel AI the providers to try, first choice first.
 *
 * Per provider of the model, the workspace's own key comes before the
 * platform's. The platform's key is used only as the key policy allows, when
 * the provider isn't paused, is within its request limits, and its price may be
 * billed. A workspace's preferred source moves to the front, or is the only one
 * tried when strict. When nothing can serve, the error says why.
 */
final readonly class AiRouter
{
    public function __construct(
        private SeatContextRepository $seats,
        private RoutePlanner $planner,
        private KeyRegistry $keys,
        private ModelCatalogResolver $resolver,
        private WorkspaceModels $models,
        private AiProviderSettings $settings,
        private ProviderPauses $pauses,
        private EndpointRateLimiter $limiter,
        private PriceGate $priceGate,
        private AiProviderTokenRefresher $refresher,
        private PendingFallbacks $fallbacks,
    ) {}

    /**
     * Route a call to a catalogue model, refusing a model the workspace's plan doesn't include.
     *
     * @return array<string, string> provider name to model id
     *
     * @throws ModelUnavailable
     */
    public function forCatalog(string $slug, string $workspaceId, ?string $userId, bool $personal = false, ?SourcePreference $preference = null): array
    {
        $model = ModelCatalog::query()->with('minPlan')->where('slug', $slug)->first();

        if ($model !== null) {
            $this->models->ensurePlanAllows($workspaceId, $model);
        }

        $chain = $this->resolver->chain($slug);

        if ($chain === []) {
            throw ModelUnavailable::notSetUp([]);
        }

        return $this->route($chain, $workspaceId, $userId, $personal, $model?->id, $preference);
    }

    /**
     * Route a call to a provider chain.
     *
     * @param  array<string, string>  $chain  provider to model id
     *
     * @return array<string, string> provider name to model id; a workspace key's name is byok-{id}
     *
     * @throws ModelUnavailable
     */
    public function route(array $chain, string $workspaceId, ?string $userId, bool $personal = false, ?string $catalogId = null, ?SourcePreference $preference = null): array
    {
        $seat = $this->seats->for($workspaceId, $userId);
        $credentials = $this->usable($seat->candidates($this->enabled(array_keys($chain)), $personal));
        $platformAllowed = $this->platformAllowed($seat, $credentials !== []);

        $preference ??= $catalogId === null ? null : $seat->preferenceFor($catalogId);
        $preferredProvider = null;

        if ($preference?->kind === ModelSourceKind::Platform) {
            $route = ModelRoute::query()->find($preference->routeId);
            $preferredProvider = $route !== null && $route->is_enabled ? $route->execution_provider : null;
            $preference = $preferredProvider === null ? null : $preference;
        }

        if ($preference?->isAutomatic() === true) {
            $preference = null;
        }

        $plan = $this->planner->plan(
            $chain,
            $credentials,
            $platformAllowed,
            ModelCatalogResolver::providerIsConfigured(...),
            $this->priceGate->allowsPlatformCall(...),
            $preference,
            $preferredProvider,
        );

        $result = [];
        $pending = [];
        $busyFor = 0;

        foreach ($plan['hops'] as $hop) {
            $name = $hop['credential'] !== null ? $this->keys->register($hop['credential']->id) : $hop['provider'];

            if ($name === null) {
                continue;
            }

            if ($hop['credential'] === null) {
                $wait = $result === [] ? $this->limiter->attempt($hop['provider'], $workspaceId) : $this->limiter->wait($hop['provider'], $workspaceId);

                if ($wait !== null) {
                    $busyFor = max($busyFor, $wait);

                    continue;
                }
            }

            if ($result !== []) {
                $pending[] = ['provider' => $name, 'workspaceId' => $hop['credential'] === null ? $workspaceId : null];
            }

            $result[$name] = $hop['model'];
        }

        $this->fallbacks->remember($pending);

        if ($result !== []) {
            return $result;
        }

        throw match (true) {
            $plan['strict'] && $preference instanceof SourcePreference => $busyFor > 0 ? ModelUnavailable::busy($busyFor) : $this->chosenSourceUnavailable($preference, $platformAllowed, $plan['unpriced'], $preferredProvider),
            $plan['unpriced'] > 0 => ModelUnavailable::priceUnverified(),
            ! $platformAllowed => ModelUnavailable::ownKeyRequired($this->keyLabels(array_keys($chain))),
            $busyFor > 0 => ModelUnavailable::busy($busyFor),
            array_filter(array_keys($chain), $this->pauses->isPaused(...)) !== [] => ModelUnavailable::paused(),
            default => ModelUnavailable::notSetUp(array_keys($chain)),
        };
    }

    /**
     * Route a call that names only a provider, such as embeddings or images: the workspace's key for it, else the platform's.
     *
     * @throws ModelUnavailable
     */
    public function forProvider(string $provider, string $workspaceId, ?string $userId): string
    {
        $seat = $this->seats->for($workspaceId, $userId);
        $credential = $this->usable($seat->candidates($this->enabled([$provider]), personalCall: false))[$provider] ?? null;

        if ($credential !== null && ($name = $this->keys->register($credential->id)) !== null) {
            return $name;
        }

        return match (true) {
            ! $this->platformAllowed($seat, false) => throw ModelUnavailable::ownKeyRequired($this->keyLabels([$provider])),
            $this->pauses->isPaused($provider) => throw ModelUnavailable::paused(),
            ! ModelCatalogResolver::providerIsConfigured($provider) => throw ModelUnavailable::notSetUp([$provider]),
            ($wait = $this->limiter->attempt($provider, $workspaceId)) !== null => throw ModelUnavailable::busy($wait),
            default => $provider,
        };
    }

    /**
     * Pick one working key per provider, renewing a one-click connection about to expire.
     *
     * @param  list<CredentialRef>  $candidates
     *
     * @return array<string, CredentialRef>
     */
    private function usable(array $candidates): array
    {
        $picked = [];

        foreach ($candidates as $credential) {
            if (isset($picked[$credential->provider])) {
                continue;
            }

            if (! $credential->expiresWithin(60)) {
                $picked[$credential->provider] = $credential;

                continue;
            }

            $stored = AiProviderCredential::query()->find($credential->id);

            if ($stored !== null && (! $stored->tokenExpiresWithin(60) || $this->refresher->refresh($stored))) {
                $picked[$credential->provider] = $credential;
            }
        }

        return $picked;
    }

    /**
     * Keep the providers workspaces may currently use keys for.
     *
     * @param  list<string>  $providers
     *
     * @return list<string>
     */
    private function enabled(array $providers): array
    {
        return array_values(array_intersect($providers, $this->settings->enabledProviders()));
    }

    /** Determine whether the platform's keys may serve, by the key policy. */
    private function platformAllowed(SeatContext $seat, bool $hasOwnKey): bool
    {
        return match ($seat->platformUsage) {
            PlatformKeyUsage::Fallback => true,
            PlatformKeyUsage::WhenNoKey => ! $hasOwnKey,
            PlatformKeyUsage::Never => false,
        };
    }

    /**
     * Get the names of the providers a workspace could add a key for.
     *
     * @param  list<string>  $providers
     *
     * @return list<string>
     */
    private function keyLabels(array $providers): array
    {
        return array_map($this->settings->label(...), $this->enabled($providers));
    }

    /** Make the error for a strict preference that can't serve. */
    private function chosenSourceUnavailable(SourcePreference $preference, bool $platformAllowed, int $unpriced, ?string $routeProvider): ModelUnavailable
    {
        $label = $preference->kind === ModelSourceKind::OwnKey ? 'Your '.$this->settings->label((string) $preference->provider).' key' : 'The chosen source';

        return ModelUnavailable::sourceUnavailable($label, match (true) {
            $preference->kind === ModelSourceKind::OwnKey => ModelSourceUnavailable::NeedsKey,
            ! $platformAllowed => ModelSourceUnavailable::PolicyNever,
            $routeProvider !== null && $this->pauses->isPaused($routeProvider) => ModelSourceUnavailable::Paused,
            $unpriced > 0 => ModelSourceUnavailable::PriceUnverified,
            default => ModelSourceUnavailable::Gone,
        });
    }
}
