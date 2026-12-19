<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\SaveFilterRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelSettings;
use Illuminate\Http\JsonResponse;

class DiscoveryRuleSaveFilterController
{
    public function __construct(
        private readonly ProviderModelSettings $settings,
    ) {}

    public function store(SaveFilterRequest $request): JsonResponse
    {
        $filter = $this->settings->saveFilter($request->admin(), $request->string('name')->toString(), $request->filters());

        return ApiResponse::created(['id' => $filter->id, 'name' => $filter->name, 'filters' => $filter->filters], 'Filter saved.');
    }
}
