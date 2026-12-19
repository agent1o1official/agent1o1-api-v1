<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Actions\Workspaces\LeaveWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

/** Let members leave workspaces. */
final class LeaveWorkspaceController extends Controller
{
    /** Leave the workspace. */
    public function store(Workspace $workspace, #[CurrentUser] User $user, LeaveWorkspace $leaveWorkspace): Response
    {
        $leaveWorkspace->handle($workspace, $user);

        return ApiResponse::noContent();
    }
}
