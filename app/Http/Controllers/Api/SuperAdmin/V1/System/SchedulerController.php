<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\System;

use App\Http\Responses\ApiResponse;
use App\Services\Admin\System\ScheduledCommands;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\JsonResponse;

/** Show the schedule and how each command last ran. */
final readonly class SchedulerController
{
    public function __construct(private ScheduledCommands $commands, private Schedule $schedule) {}

    /** Show it. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->commands->overview($this->schedule));
    }
}
