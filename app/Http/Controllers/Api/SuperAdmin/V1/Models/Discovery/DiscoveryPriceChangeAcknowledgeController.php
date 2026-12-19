<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\AcknowledgePriceChangesRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelSettings;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

class DiscoveryPriceChangeAcknowledgeController
{
    public function store(AcknowledgePriceChangesRequest $request, ProviderModelSettings $settings): JsonResponse
    {
        $count = $settings->acknowledgePriceChanges($request->admin(), Cast::strings($request->array('ids')), $request->string('reason')->toString());

        return ApiResponse::success(['count' => $count], "{$count} price change(s) marked as reviewed.");
    }
}
