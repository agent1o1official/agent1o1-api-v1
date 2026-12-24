<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\CreateTask;
use App\Actions\Orb\DeleteThreads;
use App\Actions\Orb\StartTask;
use App\Actions\Orb\UpdateTask;
use App\Data\Orb\NewTask;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\StoreTaskRequest;
use App\Http\Requests\Orb\UpdateTaskRequest;
use App\Http\Resources\Artifacts\ArtifactResource;
use App\Http\Resources\Orb\TaskResource;
use App\Http\Responses\ApiResponse;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The member's task list and each task's page: add, change and delete tasks. */
final class TaskController extends Controller
{
    private const int LIST_LIMIT = 200;

    private const int RECENT_RUNS = 10;

    /** List one list: active (the default), suggested, saved, or history; tasks that need the member come first. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        $tasks = Task::query()
            ->whereBelongsTo($workspace)
            ->whereBelongsTo($user)
            ->whereIn('status', TaskStatus::forList($request->string('list', 'active')->toString()))
            ->with(['steps', 'trigger'])
            ->orderByDesc('needs_input')
            ->latest('updated_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        return ApiResponse::success([
            'tasks' => TaskResource::collection($tasks),
            'suggested_count' => Task::query()->whereBelongsTo($workspace)->whereBelongsTo($user)->where('status', TaskStatus::Suggested)->count(),
            'schedules_paused' => OrbSettings::schedulesPaused($workspace->id, $user->id),
        ]);
    }

    /** Add a task, from scratch or from a preset, and start on it unless it has its own time or event, or start is false. */
    public function store(StoreTaskRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateTask $create, StartTask $start): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        /** @var list<string> $steps */
        $steps = $request->safe()->array('steps');

        $task = $create->handle(new NewTask(
            user: $user,
            workspace: $workspace,
            title: $request->filled('title') ? $request->string('title')->toString() : null,
            instructions: $request->filled('instructions') ? $request->string('instructions')->toString() : null,
            steps: $steps,
            preset: $request->enum('preset', TaskPreset::class),
            schedule: $request->schedule(),
            quiet: $request->has('quiet') ? $request->boolean('quiet') : null,
            options: $request->filled('options') ? Cast::array($request->validated('options')) : null,
            event: $request->event(),
        ));

        $run = $request->boolean('start', true) ? $start->handle($task) : null;

        return ApiResponse::created(['run_id' => $run?->id, 'task' => TaskResource::make($task->refresh()->load(['steps', 'trigger']))], $run instanceof Run ? 'Task added; Orb has started.' : 'Task added.');
    }

    /** Show a task's page: the task, its steps and schedule, its recent runs, and the work made for it. */
    public function show(Workspace $workspace, Task $task, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeTask($workspace, $task, $user);

        $runs = Run::query()
            ->where('runnable_type', TaskSchedules::TARGET)
            ->where('runnable_id', $task->id)
            ->latest()
            ->limit(self::RECENT_RUNS)
            ->get()
            ->map(fn (Run $run): array => [
                'id' => $run->id,
                'status' => $run->status->value,
                'trigger_type' => $run->trigger_type,
                'reply' => $run->output['reply'] ?? null,
                'error' => $run->error,
                'started_at' => $run->started_at,
                'finished_at' => $run->finished_at,
            ]);

        $artifacts = Artifact::query()->latestVersions()->where('subject_type', TaskSchedules::TARGET)->where('subject_id', $task->id)->latest()->get();

        return ApiResponse::success([
            'task' => TaskResource::make($task->load(['steps', 'trigger'])),
            'runs' => $runs,
            'artifacts' => ArtifactResource::collection($artifacts),
        ]);
    }

    /** Change a task; accepting a suggestion, by making it active, starts it. */
    public function update(UpdateTaskRequest $request, Workspace $workspace, Task $task, #[CurrentUser] User $user, UpdateTask $update, StartTask $start): JsonResponse
    {
        $this->authorizeTask($workspace, $task, $user);

        $suggested = $task->status === TaskStatus::Suggested;
        $update->handle($task->load('trigger'), $request->changes(), byMember: true);

        if ($suggested) {
            $start->handle($task);
        }

        return ApiResponse::success(['task' => TaskResource::make($task->load(['steps', 'trigger']))], 'Saved.');
    }

    /** Delete a task with its chat and schedule. */
    public function destroy(Workspace $workspace, Task $task, #[CurrentUser] User $user, DeleteThreads $deleteThreads): Response
    {
        $this->authorizeTask($workspace, $task, $user);

        $task->loadMissing('trigger');
        $task->trigger?->delete();
        $deleteThreads->handle(Thread::query()->whereKey($task->thread_id));
        $task->delete();

        return ApiResponse::noContent();
    }

    /** Check the task is the member's own in this workspace. */
    private function authorizeTask(Workspace $workspace, Task $task, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($task->workspace_id !== $workspace->id || $task->user_id !== $user->id, 404);
    }
}
