<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Responses\ApiResponse;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Http\JsonResponse;

/** Show a run's steps, without their inputs and outputs. */
final readonly class RunStepController
{
    /** List them. */
    public function index(Run $run): JsonResponse
    {
        return ApiResponse::success(array_values($run->nodeRuns()->oldest()->get()->map(fn (NodeRun $step): array => ['id' => $step->id, 'key' => $step->getAttribute('key'), 'type' => $step->getAttribute('type'), 'status' => $step->status->value, 'error' => $step->getAttribute('error'), 'attempt' => $step->getAttribute('attempt'), 'started_at' => $step->started_at, 'finished_at' => $step->finished_at])->all()));
    }
}
