<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Send a campaign again to the people it failed for. */
final readonly class CampaignRetryController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Send it again. */
    public function store(ReasonRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success(['retrying' => $this->campaigns->retryFailed($request->admin(), $campaign, $request->reason())]);
    }
}
