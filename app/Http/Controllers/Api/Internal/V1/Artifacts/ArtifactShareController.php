<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Artifacts;

use App\Actions\Artifacts\ShareArtifact;
use App\Actions\Artifacts\UnshareArtifact;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Artifacts\ShareArtifactRequest;
use App\Http\Resources\Artifacts\ArtifactResource;
use App\Http\Responses\ApiResponse;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Share a piece of work with a member of the workspace, or stop sharing it, for its creator or a manager. */
final class ArtifactShareController extends Controller
{
    /** Share it. */
    public function store(ShareArtifactRequest $request, Workspace $workspace, Artifact $artifact, #[CurrentUser] User $user, ShareArtifact $share): JsonResponse
    {
        $this->authorizeChange($workspace, $artifact, $user);

        $member = User::query()->find($request->string('user_id')->toString());
        abort_if(! $member instanceof User || ! $workspace->isMember($member), 422, 'Share only with members of this workspace.');

        $share->handle($artifact, $member, $user);

        return ApiResponse::success(['artifact' => ArtifactResource::make($artifact->load(['versions', 'shares.user']))], 'Shared.');
    }

    /** Stop sharing it with a member. */
    public function destroy(Workspace $workspace, Artifact $artifact, User $member, #[CurrentUser] User $user, UnshareArtifact $unshare): JsonResponse
    {
        $this->authorizeChange($workspace, $artifact, $user);

        $unshare->handle($artifact, $member);

        return ApiResponse::success(['artifact' => ArtifactResource::make($artifact->load(['versions', 'shares.user']))], 'No longer shared.');
    }

    /** Check the member may change who it is shared with. */
    private function authorizeChange(Workspace $workspace, Artifact $artifact, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::ArtifactView]);
        $canManage = Gate::allows('perform', [$workspace, Permission::ArtifactManage]);
        abort_if($artifact->workspace_id !== $workspace->id || ! $artifact->isAccessibleBy($user, $canManage), 404);
        abort_unless($artifact->created_by === $user->id || $canManage, 403, 'Only its creator or a manager can change who it is shared with.');
    }
}
