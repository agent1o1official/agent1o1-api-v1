<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Operations\PriceBookReport;
use Illuminate\Http\JsonResponse;

class SuperAdminModelPriceReadinessController
{
    /**
     * Whether every route the platform pays for can be billed on a verified
     * price, and what `enforce` would block today.
     */
    public function index(PriceBookReport $report): JsonResponse
    {
        return ApiResponse::success($report->report());
    }
}
