<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\SwitchWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\SwitchWorkspaceRequest;
use App\Http\Resources\Auth\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Switch the workspace the user works in. */
final class CurrentWorkspaceController extends Controller
{
    /** Switch to another workspace the user belongs to. */
    public function store(SwitchWorkspaceRequest $request, #[CurrentUser] User $user, SwitchWorkspace $switchWorkspace): JsonResponse
    {
        $switchWorkspace->handle($user, Workspace::query()->findOrFail($request->string('workspace_id')->toString()));

        return ApiResponse::success(['user' => UserResource::make($user)], 'Workspace switched.');
    }
}
