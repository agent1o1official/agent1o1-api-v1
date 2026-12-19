<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Ai\ModelPrice;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class DiscoveryPriceChangeController
{
    /**
     * Price changes the providers made, newest first: by default the ones
     * nobody has looked at yet. Each shows the price book's current price
     * for the model, so it is clear whether ours needs updating.
     */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'all'])],
            'scope' => ['sometimes', Rule::in(['catalog', 'all'])],
            'provider' => ['sometimes', 'string', 'max:60'],
        ]);

        $page = ProviderModelPriceChange::query()
            ->with('modelCatalog')
            ->when($request->query('status', 'open') === 'open', fn (Builder $query): Builder => $query->whereNull('acknowledged_at'))
            ->when($request->query('scope') === 'catalog', fn (Builder $query): Builder => $query->whereNotNull('model_catalog_id'))
            ->when($request->filled('provider'), fn (Builder $query): Builder => $query->where('provider', $request->string('provider')->toString()))
            ->latest('detected_at')
            ->paginate(min(200, (int) $request->integer('per_page', 50)));

        $prices = ModelPrice::query()
            ->whereIn('provider', $page->getCollection()->pluck('provider')->unique()->all())
            ->whereIn('model_id', $page->getCollection()->pluck('model_id')->unique()->all())
            ->get()
            ->keyBy(fn (ModelPrice $price): string => "{$price->provider}:{$price->model_id}");

        return response()->json([
            'success' => true,
            'statusCode' => 200,
            'message' => 'Success',
            'data' => $page->getCollection()->map(fn (ProviderModelPriceChange $change): array => [
                'id' => $change->id,
                'provider_model_id' => $change->provider_model_id,
                'provider' => $change->provider,
                'model_id' => $change->model_id,
                'catalog' => $change->modelCatalog === null ? null : ['id' => $change->modelCatalog->id, 'slug' => $change->modelCatalog->slug],
                'old_pricing' => $change->old_pricing,
                'new_pricing' => $change->new_pricing,
                'change_pct' => round($change->change_ratio * 100, 1),
                'our_price' => ($price = $prices->get("{$change->provider}:{$change->model_id}")) === null ? null : [
                    'id' => $price->id, 'input' => $price->input_per_mtok, 'output' => $price->output_per_mtok, 'status' => $price->status->value,
                ],
                'detected_at' => $change->detected_at,
                'acknowledged_at' => $change->acknowledged_at,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
