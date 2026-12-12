<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\ChangeMemberRole;
use App\Actions\Workspaces\RemoveMember;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\UpdateMemberRoleRequest;
use App\Http\Resources\Workspaces\MemberResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List members and manage their roles. Members are addressed by their user id. */
final class MemberController extends Controller
{
    /** List the workspace's members. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::MemberView]);

        return ApiResponse::success(['members' => MemberResource::collection($workspace->members()->with('user')->oldest('joined_at')->get())]);
    }

    /** Change a member's role. */
    public function update(UpdateMemberRoleRequest $request, Workspace $workspace, string $member, ChangeMemberRole $changeMemberRole): Response
    {
        Gate::authorize('perform', [$workspace, Permission::MemberUpdateRole]);

        $changeMemberRole->handle(
            $workspace->members()->where('user_id', $member)->firstOrFail(),
            $request->enum('role', Role::class) ?? Role::Viewer,
        );

        return ApiResponse::noContent();
    }

    /** Remove a member. */
    public function destroy(Workspace $workspace, string $member, RemoveMember $removeMember): Response
    {
        Gate::authorize('perform', [$workspace, Permission::MemberRemove]);

        $removeMember->handle($workspace->members()->where('user_id', $member)->firstOrFail());

        return ApiResponse::noContent();
    }
}
