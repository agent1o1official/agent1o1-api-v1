<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelSavedFilter;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use Illuminate\Http\JsonResponse;

class DiscoveryRuleFiltersController
{
    public function __construct(
        private readonly ProviderModelFilter $filter,
    ) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(ProviderModelSavedFilter::query()->with('superAdmin')->orderBy('name')->get()->map(fn (ProviderModelSavedFilter $filter): array => [
            'id' => $filter->id,
            'name' => $filter->name,
            'filters' => $filter->filters,
            'created_by' => $filter->superAdmin?->name,
            'count' => $this->filter->query($filter->filters)->count(),
        ])->all());
    }
}
