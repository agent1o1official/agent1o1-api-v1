<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\Admin\CustomerRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Services\Admin\Customers\RunModeration;
use Illuminate\Http\JsonResponse;

/** Cancel a run that is still going. */
final readonly class RunCancelController
{
    public function __construct(private RunModeration $runs) {}

    /** Cancel it. */
    public function store(ReasonRequest $request, Run $run): JsonResponse
    {
        return ApiResponse::success(CustomerRunResource::make($this->runs->cancel($request->admin(), $run, $request->reason()))->resolve($request), 'Run cancelled.');
    }
}
