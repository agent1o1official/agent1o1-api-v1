<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\StartCampaignRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Start a campaign, or schedule it. */
final readonly class CampaignStartController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Start it. */
    public function store(StartCampaignRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success($this->campaigns->start($request->admin(), $campaign, $request->integer('expected_count'), $request->reason())->toArray(), 'Campaign started.');
    }
}
