<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\StuckWork;
use Illuminate\Http\JsonResponse;

/** Show work that looks stuck. */
final readonly class StuckWorkController
{
    public function __construct(private StuckWork $stuck) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->stuck->report());
    }
}
