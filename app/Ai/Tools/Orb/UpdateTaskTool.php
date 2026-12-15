<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Actions\Orb\StartTask;
use App\Actions\Orb\UpdateTask;
use App\Enums\Orb\TaskStatus;
use App\Exceptions\ApiException;
use App\Models\Orb\Task;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSummary;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Change one of the member's tasks: its details, list, steps, whether it needs them, and its schedule. */
final readonly class UpdateTaskTool implements Tool
{
    public const string NAME = 'update_task';

    public function __construct(
        private Session $session,
        private ?string $currentTaskId,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Changes one of the person\'s tasks (this chat\'s task when task_id is left out): title, instructions, status (active, saved for later, stopped, or done), whether it needs their input, its steps, and its schedule. Mark a one-off task done once its work is finished and nothing waits on them; they can reopen it. Make a suggested task active only when they accepted it in this chat, which starts it.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $id = $request->filled('task_id') ? $request->string('task_id')->toString() : $this->currentTaskId;
        $task = $id === null ? null : Task::query()->where('workspace_id', $this->session->workspace_id)->where('user_id', $this->session->user_id)->with(['steps', 'trigger'])->find($id);

        if (! $task instanceof Task) {
            return 'No such task. Use list_tasks to find its id.';
        }

        $changes = array_filter([
            'title' => $request->filled('title') ? $request->string('title')->toString() : null,
            'instructions' => $request->filled('instructions') ? $request->string('instructions')->toString() : null,
            'status' => TaskStatus::tryFrom($request->string('status')->toString()),
            'needs_input' => $request->has('needs_input') ? $request->boolean('needs_input') : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($request->boolean('clear_schedule')) {
            $changes['schedule'] = null;
        } elseif ($request->filled('schedule_cron') || $request->filled('run_once_at')) {
            $changes['schedule'] = array_filter(['cron' => $request->string('schedule_cron')->toString(), 'run_once_at' => $request->string('run_once_at')->toString(), 'timezone' => $request->string('timezone')->toString()], filled(...));
        }

        $accepting = $task->status === TaskStatus::Suggested && ($changes['status'] ?? null) === TaskStatus::Active;

        if ($accepting && $this->currentTaskId !== null) {
            return 'Only the person can accept a suggestion; leave it for them.';
        }

        try {
            resolve(UpdateTask::class)->handle($task, $changes, byMember: false);
        } catch (ApiException $e) {
            return "Couldn't change the task: {$e->getMessage()}";
        }

        $next = Cast::int($task->steps()->max('position'));

        foreach (Cast::strings($request->array('add_steps')) as $title) {
            $task->steps()->create(['position' => ++$next, 'title' => $title]);
        }

        $task->steps()->whereKey(Cast::strings($request->array('complete_steps')))->whereNull('done_at')->update(['done_at' => now()]);

        if ($accepting) {
            resolve(StartTask::class)->handle($task);
        }

        return 'Task now: '.resolve(TaskSummary::class)->full($task->fresh(['steps', 'trigger']) ?? $task);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $schema->string(),
            'title' => $schema->string(),
            'instructions' => $schema->string(),
            'status' => $schema->string()->enum(['active', 'saved', 'stopped', 'done']),
            'needs_input' => $schema->boolean()->description('True when the task is waiting on the person.'),
            'add_steps' => $schema->array()->items($schema->string()),
            'complete_steps' => $schema->array()->items($schema->string())->description('Ids of steps that are now done.'),
            'schedule_cron' => $schema->string(),
            'run_once_at' => $schema->string(),
            'timezone' => $schema->string(),
            'clear_schedule' => $schema->boolean(),
        ];
    }
}
