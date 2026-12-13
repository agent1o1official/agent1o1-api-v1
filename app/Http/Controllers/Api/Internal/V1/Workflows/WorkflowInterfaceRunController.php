<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\SubmitWorkflowInterfaceRequest;
use App\Http\Resources\Runs\RunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Start a run from a filled-in run form. */
final class WorkflowInterfaceRunController extends Controller
{
    /** Start it with the form's defaults filled in. */
    public function store(SubmitWorkflowInterfaceRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, WorkflowInterface $interface, StartWorkflowRun $start): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $input */
        $input = $request->array('input');
        $breakpoints = array_values(array_map(strval(...), array_filter($request->array('breakpoints'), is_string(...))));

        $run = $start->handle($workflow, $interface->applyDefaults($workflow, $input), $user, breakpoints: $breakpoints);

        return ApiResponse::success(['run' => RunResource::make($run)], 'Run started.', 202);
    }
}
