<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\StoreTaskStepRequest;
use App\Http\Requests\Orb\UpdateTaskStepRequest;
use App\Http\Resources\Orb\TaskStepResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Orb\TaskStep;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Add, change, tick off and remove a task's steps. */
final class TaskStepController extends Controller
{
    /** Add a step at the end. */
    public function store(StoreTaskStepRequest $request, Workspace $workspace, Task $task, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeTask($workspace, $task, $user);

        $step = $task->steps()->create([
            'title' => $request->string('title')->toString(),
            'position' => Cast::int($task->steps()->max('position')) + 1,
        ]);

        return ApiResponse::created(['step' => TaskStepResource::make($step)], 'Step added.');
    }

    /** Rename, tick off or move a step. */
    public function update(UpdateTaskStepRequest $request, Workspace $workspace, Task $task, TaskStep $step, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeStep($workspace, $task, $step, $user);

        /** @var array<string, mixed> $changes */
        $changes = $request->safe()->only(['title', 'position']);
        $step->fill($changes);

        if ($request->has('done')) {
            $step->done_at = $request->boolean('done') ? ($step->done_at ?? now()) : null;
        }

        $step->save();

        return ApiResponse::success(['step' => TaskStepResource::make($step)], 'Saved.');
    }

    /** Remove a step. */
    public function destroy(Workspace $workspace, Task $task, TaskStep $step, #[CurrentUser] User $user): Response
    {
        $this->authorizeStep($workspace, $task, $step, $user);

        $step->delete();

        return ApiResponse::noContent();
    }

    /** Check the task is the member's own in this workspace. */
    private function authorizeTask(Workspace $workspace, Task $task, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($task->workspace_id !== $workspace->id || $task->user_id !== $user->id, 404);
    }

    /** Check the step belongs to the member's task. */
    private function authorizeStep(Workspace $workspace, Task $task, TaskStep $step, User $user): void
    {
        $this->authorizeTask($workspace, $task, $user);
        abort_if($step->task_id !== $task->id, 404);
    }
}
