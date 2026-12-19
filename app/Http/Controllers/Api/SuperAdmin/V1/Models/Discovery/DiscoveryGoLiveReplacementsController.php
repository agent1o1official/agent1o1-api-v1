<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\ProviderModelReplacer;
use Illuminate\Http\JsonResponse;

class DiscoveryGoLiveReplacementsController
{
    /**
     * The same model at other providers, for a model whose provider stopped listing it.
     */
    public function index(ProviderListing $providerModel, ProviderModelReplacer $replacer): JsonResponse
    {
        return ApiResponse::success($replacer->replacements($providerModel));
    }
}
