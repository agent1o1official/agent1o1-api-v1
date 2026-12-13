<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Enums\Runtime\SubagentTaskStatus;
use App\Models\Runtime\Session;
use App\Models\Runtime\SubagentTask;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\SubAgents\SubagentTasks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Sleep;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Wait for the started sub-agents and collect the answers of those that finished. */
final readonly class WaitForSubagentsTool implements Tool
{
    public const string NAME = 'wait_for_subagents';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Waits for the subagents you started to finish and returns their answers. Call it once after starting all your subtasks; if some are still running when it returns, call it again until all are collected, before you answer or combine anything.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $tasks = resolve(SubagentTasks::class);
        $deadline = microtime(true) + config()->integer('runtime.subagents.wait_seconds');

        do {
            $pending = $tasks->uncollected($this->session);

            if ($pending->isEmpty()) {
                return 'No subagent results are waiting to be collected.';
            }

            if ($pending->every(fn (SubagentTask $task): bool => $task->status->isFinished())) {
                break;
            }

            Sleep::usleep(config()->integer('runtime.subagents.poll_milliseconds') * 1000);
        } while (microtime(true) < $deadline);

        return $this->report($pending);
    }

    /**
     * Mark the finished tasks collected and report every task.
     *
     * @param  Collection<int, SubagentTask>  $pending
     */
    private function report(Collection $pending): string
    {
        $finished = $pending->filter(fn (SubagentTask $task): bool => $task->status->isFinished());
        $running = $pending->reject(fn (SubagentTask $task): bool => $task->status->isFinished());
        SubagentTask::query()->whereKey($finished->modelKeys())->update(['collected_at' => now()]);

        $lines = $finished->map(fn (SubagentTask $task): string => "## {$task->target}: {$task->task}\n".($task->status === SubagentTaskStatus::Completed ? UntrustedContent::wrap("subagent:{$task->target}", (string) $task->result) : "Failed: {$task->error}"))->all();

        foreach ($running as $task) {
            $lines[] = "## {$task->target}: {$task->task}\nStill working".($task->status === SubagentTaskStatus::AwaitingApproval ? ', waiting for the person to approve one of its actions.' : '.');
        }

        if ($running->isNotEmpty()) {
            $lines[] = "{$running->count()} subagent(s) are still working. Call ".self::NAME.' again to collect them before you answer or combine anything.';
        }

        return implode("\n\n", $lines);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
