<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Revenue\RevenueInsights;
use Illuminate\Http\JsonResponse;

/** Show how many new people finished a run soon after signing up. */
final readonly class ActivationController
{
    public function __construct(private RevenueInsights $insights) {}

    /** Show it, for the last month of sign-ups by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->insights->activation(max(1, min($request->integer('days', 30), 365))));
    }
}
