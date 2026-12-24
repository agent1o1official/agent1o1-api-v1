<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Models\Operations\ModelMargins;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Integrations\Nodes\Cast;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * One model across every provider that lists it: what each charges, what a
 * typical message would earn on each plan at that price, which of them the
 * catalog already routes to and in what order, and which is cheapest. The
 * price used is the price book's when there is one, else the provider's own
 * list price, else (marked as such) another provider's.
 */
class ProviderModelComparison
{
    public function __construct(
        private readonly ProviderModelMatcher $matcher,
        private readonly ModelMargins $margins,
        private readonly SuperAdminModelService $models,
    ) {}

    /**
     * @return array{canonical_key: string, catalog: array<string, mixed>|null, rows: list<array<string, mixed>>}
     */
    public function compare(string $canonicalKey): array
    {
        $rows = ProviderListing::query()->with('modelCatalog')->where('canonical_key', $canonicalKey)->orderBy('provider')->get();
        $linked = $rows->first(fn (ProviderListing $row): bool => $row->model_catalog_id !== null);
        $first = $rows->first();
        $catalog = $linked !== null ? $linked->modelCatalog : ($first === null ? null : $this->matcher->suggestionFor($first));

        $routes = $catalog === null ? collect() : $catalog->routes()->get()->keyBy(fn (ModelRoute $route): string => "{$route->execution_provider}:{$route->execution_model_id}");
        $positions = $routes->values()->pluck('id')->flip();
        $prices = ModelPrice::query()
            ->whereIn('provider', $rows->pluck('provider')->unique()->all())
            ->whereIn('model_id', $rows->pluck('model_id')->unique()->all())
            ->get()
            ->keyBy(fn (ModelPrice $price): string => "{$price->provider}:{$price->model_id}");

        $compared = [];

        foreach ($rows as $row) {
            $key = "{$row->provider}:{$row->model_id}";
            $route = $routes->get($key);
            $ourPrice = $prices->get($key);
            [$price, $source] = match (true) {
                $ourPrice !== null => [['input' => $ourPrice->input_per_mtok, 'output' => $ourPrice->output_per_mtok], 'price_book'],
                isset($row->pricing['input'], $row->pricing['output']) => [['input' => Cast::float($row->pricing['input']), 'output' => Cast::float($row->pricing['output'])], $row->hasReportedPricing() ? 'provider_list' : 'borrowed'],
                default => [null, null],
            };
            $margin = $price === null ? null : $this->margins->preview($price);

            $compared[] = [
                'id' => $row->id,
                'provider' => $row->provider,
                'model_id' => $row->model_id,
                'display_name' => $row->display_name,
                'status' => $row->status(Cast::int(config('model_discovery.new_window_days', 7))),
                'context_window' => $row->context_window,
                'capabilities' => $row->capabilities,
                'is_free' => $row->is_free,
                'route' => $route instanceof ModelRoute ? ['id' => $route->id, 'position' => Cast::int($positions[$route->id] ?? 0) + 1, 'is_enabled' => $route->is_enabled] : null,
                'our_price' => $ourPrice === null ? null : ['input' => $ourPrice->input_per_mtok, 'output' => $ourPrice->output_per_mtok, 'status' => $ourPrice->status->value],
                'price' => $price === null ? null : ['input' => Cast::float($price['input']), 'output' => Cast::float($price['output']), 'source' => $source],
                'cost_per_message_usd' => $margin['provider_cost_usd'] ?? null,
                'margin' => $margin === null ? null : [
                    'status' => $margin['status'],
                    'credits_per_message' => $margin['credits_per_message'],
                    'worst' => $margin['worst'],
                ],
                'cheapest' => false,
            ];
        }

        $cheapest = null;

        foreach ($compared as $index => $row) {
            if ($row['cost_per_message_usd'] === null || in_array($row['status'], ['missing', 'ignored'], true)) {
                continue;
            }

            if ($cheapest === null || $row['cost_per_message_usd'] < $compared[$cheapest]['cost_per_message_usd']) {
                $cheapest = $index;
            }
        }

        foreach ($compared as $index => $row) {
            $compared[$index]['cheapest'] = $index === $cheapest;
        }

        return [
            'canonical_key' => $canonicalKey,
            'catalog' => $catalog === null ? null : [
                'id' => $catalog->id,
                'slug' => $catalog->slug,
                'display_name' => $catalog->display_name,
                'is_active' => $catalog->is_active,
                'is_internal' => $catalog->is_internal,
            ],
            'rows' => $compared,
        ];
    }

    /**
     * Puts one route of an entry first, keeping the others in their order.
     * An internal model's routes are reordered from its catalog page, which
     * asks for an authenticator code.
     */
    public function makeFirst(SuperAdmin $actor, ModelRoute $route, string $reason): ModelCatalog
    {
        $catalog = $route->modelCatalog;

        if ($catalog->is_internal) {
            throw new HttpException(409, 'This is an internal model. Reorder its routes from its catalog page, which asks for an authenticator code.');
        }

        $order = $catalog->routes()->pluck('id')->reject(fn (string $id): bool => $id === $route->id)->prepend($route->id)->values()->all();

        return $this->models->reorder($actor, $catalog, Cast::strings($order), $reason);
    }
}
