<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Orb\TaskResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Handoffs\Handoffs;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Give a handed-over customer back to the agent, closing the task. */
final class HandoffHandBackController extends Controller
{
    /**
     * Hand it back.
     *
     * @throws TaskChangeRefused
     */
    public function store(Workspace $workspace, Task $task, #[CurrentUser] User $user, Handoffs $handoffs): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($task->workspace_id !== $workspace->id || $task->user_id !== $user->id, 404);

        $handoffs->handBack($task->load(['thread', 'trigger']));

        return ApiResponse::success(['task' => TaskResource::make($task->refresh()->load(['steps', 'trigger']))], 'Handed back to the agent.');
    }
}
