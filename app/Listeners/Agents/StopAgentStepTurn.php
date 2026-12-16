<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Actions\Runtime\CancelTurn;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runs\NodeRunFinished;
use App\Models\Runtime\Turn;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stop the agent's turn when the Agent step waiting on it ends another way: its run cancelled or failed, or its wait timed out.
 *
 * An agent that paused for an approval carries on in a later turn, so that one is stopped too. Otherwise the agent would carry on working, spending credits and taking actions, for a step nobody is waiting on.
 */
final readonly class StopAgentStepTurn
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private CancelTurn $cancel) {}

    /**
     * Handle the event.
     */
    public function handle(NodeRunFinished $event): void
    {
        $step = $event->nodeRun;

        if ($step->type !== 'agent' || $step->status === NodeRunStatus::Completed) {
            return;
        }

        $turnId = Cast::string($step->output['awaiting_turn_id'] ?? '');
        $turn = $turnId === '' ? null : Turn::query()->find($turnId);

        if (! $turn instanceof Turn) {
            return;
        }

        $working = $turn->status->isFinished() ? $this->continuation($turn) : $turn;

        if ($working instanceof Turn) {
            $this->cancel->handle($working);
        }
    }

    /**
     * Get the unfinished turn that carried the step's turn on after a decision.
     */
    private function continuation(Turn $turn): ?Turn
    {
        return Turn::query()
            ->where('session_id', $turn->session_id)
            ->whereKeyNot($turn->id)
            ->where('created_at', '>=', $turn->created_at)
            ->whereNotIn('status', [TurnStatus::Completed, TurnStatus::Failed, TurnStatus::Cancelled])
            ->whereHas('userMessage', fn (Builder $message): Builder => $message->where('role', MessageRole::Decision))
            ->oldest()
            ->oldest('id')
            ->first();
    }
}
