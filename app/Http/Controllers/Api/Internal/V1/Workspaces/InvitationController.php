<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\InviteMember;
use App\Actions\Workspaces\RevokeInvitation;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\InviteMemberRequest;
use App\Http\Resources\Workspaces\InvitationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Send and withdraw invitations. */
final class InvitationController extends Controller
{
    /** List the invitations nobody has accepted yet. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::InvitationView]);

        return ApiResponse::success(['invitations' => InvitationResource::collection($workspace->invitations()->pending()->latest()->get())]);
    }

    /** Invite someone by email. */
    public function store(InviteMemberRequest $request, Workspace $workspace, #[CurrentUser] User $user, InviteMember $inviteMember): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::MemberInvite]);

        $invitation = $inviteMember->handle(
            $workspace,
            $request->string('email')->toString(),
            $request->enum('role', Role::class) ?? Role::Viewer,
            $user,
            $request->string('personal_note')->trim()->toString() ?: null,
        );

        return ApiResponse::created(['invitation' => InvitationResource::make($invitation)], 'Invitation sent successfully.');
    }

    /** Withdraw an invitation. */
    public function destroy(Workspace $workspace, WorkspaceInvitation $invitation, RevokeInvitation $revokeInvitation): Response
    {
        Gate::authorize('perform', [$workspace, Permission::MemberInvite]);

        $revokeInvitation->handle($invitation);

        return ApiResponse::noContent();
    }
}
