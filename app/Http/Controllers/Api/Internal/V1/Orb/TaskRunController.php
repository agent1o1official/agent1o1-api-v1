<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\RunTask;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run an active task now, without waiting for its schedule. */
final class TaskRunController extends Controller
{
    /**
     * Start the run.
     *
     * @throws TaskChangeRefused
     */
    public function store(Workspace $workspace, Task $task, #[CurrentUser] User $user, RunTask $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($task->workspace_id !== $workspace->id || $task->user_id !== $user->id, 404);

        if (! $task->isActive()) {
            throw new TaskChangeRefused('Only an active task can run.');
        }

        $started = $run->handle($task->loadMissing('thread.runtimeSession'), TriggerType::Manual->value, [], 'Run this task now.');

        return ApiResponse::success(['run_id' => $started->id, 'status' => $started->status->value], 'Running.', 202);
    }
}
