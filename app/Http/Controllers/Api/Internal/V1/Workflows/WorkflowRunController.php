<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\StartRunRequest;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run a workflow by hand. */
final class WorkflowRunController extends Controller
{
    /** Start a run of its published version. */
    public function store(StartRunRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, StartWorkflowRun $start): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $input */
        $input = $request->array('input');
        $breakpoints = array_values(array_map(strval(...), array_filter($request->array('breakpoints'), is_string(...))));

        $run = $start->handle($workflow, $input, $user, breakpoints: $breakpoints);

        return ApiResponse::success(['run' => RunResource::make($run->load('nodeRuns.creditTransaction'))], 'Run started.', 202);
    }
}
