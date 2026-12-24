<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\CreateWorkspace;
use App\Actions\Workspaces\DeleteWorkspace;
use App\Actions\Workspaces\UpdateWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\StoreWorkspaceRequest;
use App\Http\Requests\Workspaces\UpdateWorkspaceRequest;
use App\Http\Resources\Workspaces\WorkspaceListResource;
use App\Http\Resources\Workspaces\WorkspaceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create and manage workspaces. */
final class WorkspaceController extends Controller
{
    /** List the workspaces the user belongs to. */
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success(['workspaces' => WorkspaceListResource::collection($user->workspaces()->oldest('workspace_members.created_at')->get())]);
    }

    /** Create a workspace owned by the user. */
    public function store(StoreWorkspaceRequest $request, #[CurrentUser] User $user, CreateWorkspace $createWorkspace): JsonResponse
    {
        $workspace = $createWorkspace->handle($user, $request->string('name')->toString(), $request->string('timezone', 'UTC')->toString());

        return ApiResponse::created(['workspace' => WorkspaceResource::make($workspace)], 'Workspace created successfully.');
    }

    /** Show a workspace. */
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        return ApiResponse::success(['workspace' => WorkspaceResource::make($workspace)]);
    }

    /** Change a workspace's settings. */
    public function update(UpdateWorkspaceRequest $request, Workspace $workspace, UpdateWorkspace $updateWorkspace): JsonResponse
    {
        Gate::authorize('update', $workspace);

        return ApiResponse::success(
            ['workspace' => WorkspaceResource::make($updateWorkspace->handle($workspace, $request->settings()))],
            'Workspace updated successfully.',
        );
    }

    /** Delete a workspace. */
    public function destroy(Workspace $workspace, DeleteWorkspace $deleteWorkspace): Response
    {
        Gate::authorize('delete', $workspace);

        $deleteWorkspace->handle($workspace);

        return ApiResponse::noContent();
    }
}
