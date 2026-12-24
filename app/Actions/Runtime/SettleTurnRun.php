<?php

declare(strict_types=1);

namespace App\Actions\Runtime;

use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runs\RunCancelled;
use App\Models\Runs\Run;
use App\Models\Runtime\Message;
use App\Models\Runtime\Turn;

/**
 * Settle the run a turn was started for with the turn's outcome and reply, telling whatever waits on runs that it ended.
 *
 * A turn paused on a decision leaves the run waiting, and its continuation
 * settles it. A paused turn closed because the member moved on settles the
 * run with what it had answered so far.
 */
final readonly class SettleTurnRun
{
    /**
     * Handle the turn.
     */
    public function handle(Turn $turn): void
    {
        $run = $turn->run_id === null ? null : Run::query()->find($turn->run_id);

        if (! $run instanceof Run || $run->status->isTerminal()) {
            return;
        }

        if ($turn->status === TurnStatus::AwaitingApproval) {
            $run->update(['status' => RunStatus::AwaitingApproval]);

            return;
        }

        $reply = $turn->reply_message_id === null ? null : Message::query()->whereKey($turn->reply_message_id)->value('content');
        $output = is_string($reply) ? ['reply' => $reply] : null;

        match ($turn->status) {
            TurnStatus::Completed => $run->markCompleted($output),
            TurnStatus::Cancelled => $this->cancel($run, $output),
            default => $run->forceFill(['output' => $output])->markFailed($turn->error ?? 'The agent stopped without answering.'),
        };
    }

    /**
     * Close the run as cancelled, keeping what was answered so far.
     *
     * @param  ?array<string, mixed>  $output
     */
    private function cancel(Run $run, ?array $output): void
    {
        $run->update(['status' => RunStatus::Cancelled, 'output' => $output, 'finished_at' => now()]);
        event(new RunCancelled($run));
    }
}
