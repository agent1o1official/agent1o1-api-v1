<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\OperationsHealth;
use Illuminate\Http\JsonResponse;

/** Show messaging channel traffic and failures. */
final readonly class ChannelHealthController
{
    public function __construct(private OperationsHealth $health) {}

    /** Show it for the last hours, a day by default. */
    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::success($this->health->channels(max(1, min($request->integer('hours', 24), 720))));
    }
}
