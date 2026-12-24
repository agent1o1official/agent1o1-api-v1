<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Check whether a workflow's draft would publish, without publishing it. */
final class WorkflowValidationController extends PublicController
{
    /** Check it. */
    public function store(Request $request, Workflow $workflow, GraphValidator $validator): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);
        $graph = $workflow->draftGraph();
        $issues = $validator->issues($graph['nodes'], $graph['edges'], $workflow->workspace_id, $workflow->id);

        return ApiResponse::success(['valid' => $issues === [], 'issues' => GraphValidator::texts($issues)]);
    }
}
