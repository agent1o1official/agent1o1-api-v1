<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Actions\Workflows\RetryWorkflowRun;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Workflows\RetryRunRequest;
use App\Http\Resources\Runs\PublicRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use Illuminate\Http\JsonResponse;

/** Run a finished run again over the public API. */
final class RunRetryController extends PublicController
{
    /** Retry it as a new run, from the start or one step. */
    public function store(RetryRunRequest $request, Run $run, RetryWorkflowRun $retry): JsonResponse
    {
        abort_if($run->workspace_id !== $this->workspace($request)->id, 404);
        $again = $retry->handle($run, fromNodeKey: $request->filled('from_node_key') ? $request->string('from_node_key')->toString() : null);

        return ApiResponse::success(['run' => PublicRunResource::make($again->load('nodeRuns.creditTransaction'))], 'Run retried.', 202);
    }
}
