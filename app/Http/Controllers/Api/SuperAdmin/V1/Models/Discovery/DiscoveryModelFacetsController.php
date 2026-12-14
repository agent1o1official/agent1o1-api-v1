<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\ListProviderModelsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use Illuminate\Http\JsonResponse;

class DiscoveryModelFacetsController
{
    public function __construct(
        private readonly ProviderModelFilter $filter,
    ) {}

    /**
     * Counts for the filter sidebar, under the other filters in use.
     */
    public function index(ListProviderModelsRequest $request): JsonResponse
    {
        return ApiResponse::success($this->filter->facets($request->filters()));
    }
}
