<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\CustomerRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Services\Admin\Customers\RunModeration;
use Illuminate\Http\JsonResponse;

/** Start a finished run again as a new run. */
final readonly class RunRetryController
{
    public function __construct(private RunModeration $runs) {}

    /** Retry it. */
    public function store(ReasonRequest $request, Run $run): JsonResponse
    {
        return ApiResponse::created(CustomerRunResource::make($this->runs->retry($request->admin(), $run, $request->reason()))->resolve($request), 'Run restarted as a new run.');
    }
}
