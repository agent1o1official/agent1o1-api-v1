<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Revenue;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueInsights;
use Illuminate\Http\JsonResponse;

/** Show subscriptions whose payment is failing. */
final readonly class FailedPaymentController
{
    public function __construct(private RevenueInsights $insights) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->insights->failedPayments());
    }
}
