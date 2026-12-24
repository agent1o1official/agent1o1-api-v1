<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Workflows\ReplaceGraphRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read and replace a workflow's draft graph; the draft may be unfinished, only publishing checks it in full. */
final class WorkflowGraphController extends PublicController
{
    /** Show the draft. */
    public function show(Request $request, Workflow $workflow): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);

        return ApiResponse::success(['graph' => $workflow->draftGraph(), 'has_unpublished_changes' => $workflow->has_unpublished_changes]);
    }

    /** Replace the draft. */
    public function update(ReplaceGraphRequest $request, Workflow $workflow, ReplaceWorkflowGraph $replace): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);
        $replace->handle($workflow, $request->graph());

        return ApiResponse::success(['graph' => $workflow->draftGraph()], 'Graph saved.');
    }
}
