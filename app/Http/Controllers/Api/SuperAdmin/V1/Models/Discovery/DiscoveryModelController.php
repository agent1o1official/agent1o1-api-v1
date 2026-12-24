<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\Models\Discovery\ListProviderModelsRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelResource;
use App\Http\Resources\Admin\Models\SuperAdminModelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use App\Services\Admin\Models\Discovery\ProviderModelMatcher;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

class DiscoveryModelController
{
    public function __construct(
        private readonly ProviderModelFilter $filter,
        private readonly ProviderModelMatcher $matcher,
    ) {}

    /**
     * The staged models, filtered and sorted. Defaults to the chat models
     * that are still available to import.
     */
    public function index(ListProviderModelsRequest $request): JsonResponse
    {
        $filters = $request->filters();

        $page = $this->filter->sort($this->filter->query($filters), $filters)
            ->with('modelCatalog')
            ->paginate(min(200, (int) $request->integer('per_page', 50)))
            ->withQueryString();

        $siblings = $this->matcher->siblingCounts(Cast::strings($page->getCollection()->pluck('canonical_key')->all()));

        $page->getCollection()->each(function (ProviderListing $model) use ($siblings): void {
            $model->setRelation('suggestedCatalog', $this->matcher->suggestionFor($model));
            $model->setAttribute('sibling_count', $siblings[$model->canonical_key] ?? 0);
        });

        return ApiResponse::paginated(ProviderModelResource::collection($page));
    }

    /**
     * One staged model in full: its raw listing, the same model at other
     * providers, and the catalog entry it is (or would be) a route of.
     */
    public function show(AdminRequest $request, ProviderListing $providerModel): JsonResponse
    {
        $providerModel->load('modelCatalog.routes', 'modelCatalog.minPlan');
        $suggested = $this->matcher->suggestionFor($providerModel);
        $siblings = $this->matcher->siblings($providerModel);

        $providerModel->setRelation('suggestedCatalog', $suggested);
        $providerModel->setAttribute('sibling_count', $siblings->count());

        return ApiResponse::success([
            ...new ProviderModelResource($providerModel)->resolve($request),
            'raw' => $providerModel->raw,
            'siblings' => ProviderModelResource::collection($siblings)->resolve($request),
            'catalog' => $providerModel->modelCatalog === null ? null : new SuperAdminModelResource($providerModel->modelCatalog)->resolve($request),
        ]);
    }
}
