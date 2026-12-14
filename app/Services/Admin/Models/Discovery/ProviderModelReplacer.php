<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\SuperAdminModelService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * When a provider stops listing a model the catalog routes to, the same
 * model is often still on sale elsewhere. This finds those copies and swaps
 * one in: the replacement becomes an enabled route where the gone one was,
 * then the gone route is switched off, so the entry never has nothing to run
 * on. Both steps go through the catalog's own service and are audited.
 */
class ProviderModelReplacer
{
    public function __construct(private readonly SuperAdminModelService $models) {}

    /**
     * The same model at other providers, still listed, best first: a
     * verified price, then the cheapest.
     *
     * @return list<array<string, mixed>>
     */
    public function replacements(ProviderListing $gone): array
    {
        return array_values(ProviderListing::query()
            ->where('canonical_key', $gone->canonical_key)
            ->whereKeyNot($gone->id)
            ->whereNull('missing_since')
            ->whereNull('ignored_at')
            ->where('kind', ProviderModelKind::Chat->value)
            ->get()
            ->map(function (ProviderListing $candidate) use ($gone): array {
                $price = ModelPrice::query()->where('provider', $candidate->provider)->where('model_id', $candidate->model_id)->first();

                return [
                    'id' => $candidate->id,
                    'provider' => $candidate->provider,
                    'model_id' => $candidate->model_id,
                    'display_name' => $candidate->display_name,
                    'pricing' => $candidate->pricing,
                    'price_status' => $price?->status?->value,
                    'already_a_route' => $gone->model_catalog_id !== null && ModelRoute::query()
                        ->where('model_catalog_id', $gone->model_catalog_id)
                        ->where('execution_provider', $candidate->provider)
                        ->where('execution_model_id', $candidate->model_id)
                        ->exists(),
                ];
            })
            ->sortBy([
                fn (array $a, array $b): int => ($b['price_status'] === 'verified') <=> ($a['price_status'] === 'verified'),
                fn (array $a, array $b): int => ($a['pricing']['input'] ?? INF) <=> ($b['pricing']['input'] ?? INF),
            ])
            ->values()
            ->all());
    }

    public function replace(SuperAdmin $actor, ProviderListing $gone, ProviderListing $replacement, string $reason): ModelRoute
    {
        if ($gone->model_catalog_id === null || $gone->missing_since === null) {
            throw new HttpException(409, 'Only a model the catalog routes to that its provider no longer lists can be replaced.');
        }

        if ($replacement->canonical_key !== $gone->canonical_key || $replacement->missing_since !== null) {
            throw ValidationException::withMessages(['replacement_id' => 'Pick the same model at another provider that still lists it.']);
        }

        $catalog = $gone->modelCatalog()->firstOrFail();
        $reason = "[replace gone model] {$reason}";

        return DB::transaction(function () use ($actor, $gone, $replacement, $catalog, $reason): ModelRoute {
            $goneRoute = $catalog->routes()->where('execution_provider', $gone->provider)->where('execution_model_id', $gone->model_id)->first();
            $route = $catalog->routes()->where('execution_provider', $replacement->provider)->where('execution_model_id', $replacement->model_id)->first();

            if ($route === null) {
                $route = $this->models->addRoute($actor, $catalog, array_filter([
                    'execution_provider' => $replacement->provider,
                    'execution_model_id' => $replacement->model_id,
                    'is_enabled' => true,
                    'priority' => $goneRoute?->priority,
                ], fn (mixed $value): bool => $value !== null), $reason);
            } elseif (! $route->is_enabled) {
                $route = $this->models->updateRoute($actor, $catalog, $route, ['is_enabled' => true], $reason);
            }

            if ($goneRoute !== null && $goneRoute->is_enabled) {
                $this->models->updateRoute($actor, $catalog, $goneRoute, ['is_enabled' => false], $reason);
            }

            $replacement->forceFill(['model_catalog_id' => $catalog->id])->save();

            return $route;
        });
    }
}
