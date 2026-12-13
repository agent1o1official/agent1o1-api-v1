<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Handoffs\Handoffs;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Send the owner's own words to the customer a handoff task is about. */
final class HandoffReplyController extends Controller
{
    /**
     * Send it.
     *
     * @throws TaskChangeRefused
     */
    public function store(Request $request, Workspace $workspace, Task $task, #[CurrentUser] User $user, Handoffs $handoffs): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($task->workspace_id !== $workspace->id || $task->user_id !== $user->id, 404);
        $request->validate(['text' => ['required', 'string', 'max:4000']]);

        $handoffs->reply($task, $request->string('text')->toString());

        return ApiResponse::success(null, 'Sent to the customer.');
    }
}
