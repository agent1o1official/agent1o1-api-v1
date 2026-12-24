<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Stop a scheduled or sending campaign; whoever already got it keeps it. */
final readonly class CampaignCancelController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Stop it. */
    public function store(ReasonRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success($this->campaigns->cancel($request->admin(), $campaign, $request->reason())->toArray());
    }
}
