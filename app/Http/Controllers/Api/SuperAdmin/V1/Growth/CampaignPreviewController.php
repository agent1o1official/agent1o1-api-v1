<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Growth\Campaigns;
use Illuminate\Http\JsonResponse;

/** Show who a campaign would reach. */
final readonly class CampaignPreviewController
{
    public function __construct(private Campaigns $campaigns) {}

    /** Show the count and a few names. */
    public function index(BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success($this->campaigns->preview($campaign));
    }
}
