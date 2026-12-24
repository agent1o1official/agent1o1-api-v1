<?php

declare(strict_types=1);

namespace App\Services\Runtime\SubAgents;

use App\Data\Runtime\SubagentTarget;
use App\Enums\Runtime\SubagentTaskStatus;
use App\Enums\Runtime\TurnStatus;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Runtime\SubagentTask;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Database\Eloquent\Collection;

/**
 * Hand tasks to sub-agents, each in a child session of its own, and track them as the child's turns settle.
 *
 * A child starts fresh: it sees only its task, talks with the same member,
 * and hands out no tasks itself.
 */
final readonly class SubagentTasks
{
    private const string STEP_LIMIT_NOTE = '[This subagent reached its step limit before finishing, so its work may be incomplete.]';

    public function __construct(private TurnLoop $loop) {}

    /** Start a task in a new child session, or get why it can't start. */
    public function start(Session $parent, SubagentTarget $target, string $task): SubagentTask|string
    {
        $this->failStale($parent);

        if (SubagentTask::query()->where('parent_session_id', $parent->id)->whereIn('status', [SubagentTaskStatus::Running, SubagentTaskStatus::AwaitingApproval])->count() >= config()->integer('runtime.subagents.max_running')) {
            return 'Subagent limit reached. Wait for running subagents to finish, or batch the work into fewer subtasks.';
        }

        $child = Session::query()->create([
            'workspace_id' => $parent->workspace_id,
            'user_id' => $parent->user_id,
            'host' => $target->host,
            'host_id' => $target->hostId,
            'parent_session_id' => $parent->id,
            'title' => mb_substr($task, 0, 80),
        ]);

        $subagentTask = SubagentTask::query()->create([
            'workspace_id' => $parent->workspace_id,
            'parent_session_id' => $parent->id,
            'session_id' => $child->id,
            'target' => $target->name,
            'task' => $task,
            'status' => SubagentTaskStatus::Running,
        ]);

        $this->loop->send($child, $task);

        return $subagentTask->refresh();
    }

    /** Bring a child session's task in line with its turn: waiting on approval, done with the reply, or failed. */
    public function track(Turn $turn): void
    {
        if (Session::query()->whereKey($turn->session_id)->value('parent_session_id') === null) {
            return;
        }

        $task = SubagentTask::query()->where('session_id', $turn->session_id)->whereIn('status', [SubagentTaskStatus::Running, SubagentTaskStatus::AwaitingApproval])->first();

        if (! $task instanceof SubagentTask) {
            return;
        }

        match ($turn->status) {
            TurnStatus::AwaitingApproval => $task->update(['status' => SubagentTaskStatus::AwaitingApproval]),
            TurnStatus::Completed => $task->update(['status' => SubagentTaskStatus::Completed, 'result' => $this->result($turn), 'finished_at' => now()]),
            TurnStatus::Failed, TurnStatus::Cancelled => $task->update(['status' => SubagentTaskStatus::Failed, 'error' => $turn->error ?? 'The subagent stopped before it finished.', 'finished_at' => now()]),
            default => null,
        };
    }

    /** Get the sub-agent's answer, telling the parent when it ran out of steps before finishing. */
    private function result(Turn $turn): string
    {
        $reply = Message::query()->find($turn->reply_message_id);
        $content = $reply->content ?? '';

        return $reply?->reachedStepLimit() === true ? trim($content."\n\n".self::STEP_LIMIT_NOTE) : $content;
    }

    /**
     * Get the tasks the parent hasn't collected yet.
     *
     * @return Collection<int, SubagentTask>
     */
    public function uncollected(Session $parent): Collection
    {
        $this->failStale($parent);

        return SubagentTask::query()->where('parent_session_id', $parent->id)->whereNull('collected_at')->oldest()->oldest('id')->get();
    }

    /** Fail running tasks whose child has had nothing happen for longer than any turn runs and has no turn still working; a stuck turn is failed by the stale-turn sweep, which fails its task. */
    private function failStale(Session $parent): void
    {
        SubagentTask::query()
            ->where('parent_session_id', $parent->id)
            ->where('status', SubagentTaskStatus::Running)
            ->where('updated_at', '<', now()->subMinutes(config()->integer('runtime.turn_stale_after_minutes')))
            ->whereNotIn('session_id', Turn::query()->whereIn('status', [...TurnStatus::inFlight(), TurnStatus::Waiting])->select('session_id'))
            ->update(['status' => SubagentTaskStatus::Failed, 'error' => 'The subagent stopped responding.', 'finished_at' => now(), 'updated_at' => now()]);
    }
}
