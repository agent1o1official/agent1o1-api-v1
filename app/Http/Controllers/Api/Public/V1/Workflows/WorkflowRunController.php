<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Actions\Workflows\StartWorkflowRun;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Workflows\StartRunRequest;
use App\Http\Resources\Runs\PublicRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use Illuminate\Http\JsonResponse;

/** Run a workflow over the public API. */
final class WorkflowRunController extends PublicController
{
    /** Start a run of its published version. */
    public function store(StartRunRequest $request, Workflow $workflow, StartWorkflowRun $start): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);

        /** @var array<string, mixed> $input */
        $input = $request->array('input');

        return ApiResponse::success(['run' => PublicRunResource::make($start->handle($workflow, $input, triggerType: 'api')->load('nodeRuns.creditTransaction'))], 'Run started.', 202);
    }
}
