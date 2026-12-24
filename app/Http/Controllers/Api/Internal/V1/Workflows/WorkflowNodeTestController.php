<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\TestWorkflowNodeRequest;
use App\Http\Resources\Runs\NodeRunDetailResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Diagnostics\NodeTester;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run one draft step for real; editing rights alone mustn't fire its side effects, so it also needs run rights. */
final class WorkflowNodeTestController extends Controller
{
    /** Test the step. */
    public function store(TestWorkflowNodeRequest $request, Workspace $workspace, Workflow $workflow, WorkflowNode $node, #[CurrentUser] User $user, NodeTester $tester): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($workflow->workspace_id !== $workspace->id || $node->workflow_id !== $workflow->id, 404);

        /** @var array<string, mixed> $input */
        $input = $request->array('input');
        /** @var array<string, mixed> $upstream */
        $upstream = $request->array('nodes');
        /** @var ?array<string, mixed> $config */
        $config = $request->filled('config') ? $request->array('config') : null;

        return ApiResponse::success(['node_run' => NodeRunDetailResource::make($tester->test($workflow, $node, $input, $upstream, $user, $config))], 'Node executed.');
    }
}
