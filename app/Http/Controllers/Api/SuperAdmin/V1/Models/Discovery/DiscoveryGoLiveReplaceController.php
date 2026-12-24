<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\ReplaceGoneModelRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\ProviderModelReplacer;
use Illuminate\Http\JsonResponse;

class DiscoveryGoLiveReplaceController
{
    public function store(ReplaceGoneModelRequest $request, ProviderListing $providerModel, ProviderModelReplacer $replacer): JsonResponse
    {
        $replacement = ProviderListing::query()->findOrFail($request->string('replacement_id')->toString());
        $route = $replacer->replace($request->admin(), $providerModel, $replacement, $request->string('reason')->toString());

        return ApiResponse::success(['route_id' => $route->id, 'model_catalog_id' => $route->model_catalog_id], "Now served by {$replacement->provider}. The gone route is switched off.");
    }
}
