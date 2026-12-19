<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\AcceptInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\AcceptInvitationRequest;
use App\Http\Resources\Workspaces\WorkspaceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Join workspaces from invitation links. */
final class AcceptInvitationController extends Controller
{
    /** Accept the invitation the token belongs to. */
    public function store(AcceptInvitationRequest $request, #[CurrentUser] User $user, AcceptInvitation $acceptInvitation): JsonResponse
    {
        $member = $acceptInvitation->handle($user, $request->string('token')->toString());

        return ApiResponse::success(['workspace' => WorkspaceResource::make($member->workspace)], 'Invitation accepted.');
    }
}
