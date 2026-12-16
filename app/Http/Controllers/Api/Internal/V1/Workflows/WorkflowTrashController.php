<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\ForceDeleteWorkflow;
use App\Actions\Workflows\RestoreWorkflow;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, bring back and permanently delete trashed workflows. */
final class WorkflowTrashController extends Controller
{
    /** List the trash, most recently trashed first. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        $workflows = Workflow::query()->onlyTrashed()->where('workspace_id', $workspace->id)->visible()
            ->latest('deleted_at')->orderByDesc('id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))->withQueryString();

        return ApiResponse::cursorPaginated(WorkflowResource::collection($workflows));
    }

    /** Bring one back, within the plan, since a trashed workflow stops counting. */
    public function update(Workspace $workspace, string $workflow, RestoreWorkflow $restore, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        $trashed = $restore->handle($this->trashed($workspace, $workflow), $user);

        return ApiResponse::success(['workflow' => WorkflowResource::make($trashed)], 'Workflow restored successfully.');
    }

    /** Delete one for good, with the hidden children the engine made for it. */
    public function destroy(Workspace $workspace, string $workflow, ForceDeleteWorkflow $forceDelete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        $forceDelete->handle($this->trashed($workspace, $workflow));

        return ApiResponse::noContent();
    }

    /** Find a trashed workflow of the workspace. */
    private function trashed(Workspace $workspace, string $id): Workflow
    {
        return Workflow::query()->onlyTrashed()->where('workspace_id', $workspace->id)->whereKey($id)->firstOrFail();
    }
}
