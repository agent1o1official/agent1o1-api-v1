<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Pricing\PricingOverview;
use Illuminate\Http\JsonResponse;

/** Show the plans side by side with who pays for each. */
final readonly class PricingOverviewController
{
    public function __construct(private PricingOverview $overview) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->overview->build());
    }
}
