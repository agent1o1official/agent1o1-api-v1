<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Experiment;
use App\Services\Admin\Intelligence\ExperimentLab;
use Illuminate\Http\JsonResponse;

/** Start or stop an experiment. */
final readonly class ExperimentRunController
{
    public function __construct(private ExperimentLab $lab) {}

    /** Start it. */
    public function store(ReasonRequest $request, Experiment $experiment): JsonResponse
    {
        return ApiResponse::success($this->lab->start($request->admin(), $experiment, $request->reason())->toArray());
    }

    /** Stop it. */
    public function destroy(ReasonRequest $request, Experiment $experiment): JsonResponse
    {
        return ApiResponse::success($this->lab->stop($request->admin(), $experiment, $request->reason())->toArray());
    }
}
