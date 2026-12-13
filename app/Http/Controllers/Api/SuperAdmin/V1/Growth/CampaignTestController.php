<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Send a campaign to yourself first. */
final readonly class CampaignTestController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Send it. */
    public function store(AdminRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        $this->campaigns->test($request->admin(), $campaign);

        return ApiResponse::success(null, 'Test sent to your member account.');
    }
}
