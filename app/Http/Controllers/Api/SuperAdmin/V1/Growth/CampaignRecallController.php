<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Take a sent campaign back out of members' notification bells; emails already sent can't be recalled. */
final readonly class CampaignRecallController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Recall it. */
    public function store(ReasonRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success(['removed' => $this->campaigns->recall($request->admin(), $campaign, $request->reason())]);
    }
}
