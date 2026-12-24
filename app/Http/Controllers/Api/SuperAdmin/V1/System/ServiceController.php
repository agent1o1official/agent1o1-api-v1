<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\OperationsHealth;
use Illuminate\Http\JsonResponse;

/** Show which outside services are set up. */
final readonly class ServiceController
{
    public function __construct(private OperationsHealth $health) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->health->services());
    }
}
