<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\GoLiveRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\ProviderModelGoLive;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

class DiscoveryGoLiveGoLiveController
{
    /**
     * Import, switch the route on and switch the model on for members, in one
     * step, for models whose price is already verified.
     */
    public function store(GoLiveRequest $request, ProviderModelGoLive $goLive): JsonResponse
    {
        $models = ProviderListing::query()->whereKey(Cast::strings($request->array('ids')))->get();
        $result = $goLive->goLive($request->admin(), $models, $request->string('reason')->toString());

        return ApiResponse::success($result, sprintf('%d live, %d skipped, %d failed.', $result['live'], $result['skipped'], $result['failed']));
    }
}
