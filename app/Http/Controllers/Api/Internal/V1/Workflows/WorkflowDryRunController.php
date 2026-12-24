<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\CheckWorkflowRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Diagnostics\DryRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Walk a workflow graph without calling anything. */
final class WorkflowDryRunController extends Controller
{
    /** Simulate it with the given input. */
    public function store(CheckWorkflowRequest $request, Workspace $workspace, Workflow $workflow, DryRunner $dryRunner): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $input */
        $input = $request->array('input');

        return ApiResponse::success(['dry_run' => $dryRunner->run($request->graph($workflow), $input, $workspace)]);
    }
}
