<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Data\Workflows\ValidationIssue;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\CheckWorkflowRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Check a workflow graph with the publish rules, without publishing. */
final class WorkflowValidationController extends Controller
{
    /** List what would keep it from publishing. */
    public function store(CheckWorkflowRequest $request, Workspace $workspace, Workflow $workflow, GraphValidator $validator): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $graph = $request->graph($workflow);
        $issues = $validator->issues($graph['nodes'], $graph['edges'], $workspace->id, $workflow->id);

        return ApiResponse::success([
            'valid' => $issues === [],
            'issues' => GraphValidator::texts($issues),
            'details' => array_map(fn (ValidationIssue $issue): array => $issue->toArray(), $issues),
        ]);
    }
}
