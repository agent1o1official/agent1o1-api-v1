<?php

declare(strict_types=1);

namespace App\Listeners\Runtime;

use App\Enums\Runs\RunStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Runs\Run;
use App\Models\Runtime\Message;

/** Settle the run a turn was started for with the turn's outcome and reply; a turn paused on a decision leaves the run waiting, and its continuation settles it. */
final readonly class SettleTurnRun
{
    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $run = $turn->run_id === null ? null : Run::query()->find($turn->run_id);

        if (! $run instanceof Run || $run->status->isTerminal()) {
            return;
        }

        if ($turn->status === TurnStatus::AwaitingApproval) {
            $run->update(['status' => RunStatus::AwaitingApproval]);

            return;
        }

        $reply = $turn->reply_message_id === null ? null : Message::query()->whereKey($turn->reply_message_id)->value('content');

        $run->update([
            'status' => match ($turn->status) {
                TurnStatus::Completed => RunStatus::Completed,
                TurnStatus::Cancelled => RunStatus::Cancelled,
                default => RunStatus::Failed,
            },
            'output' => is_string($reply) ? ['reply' => $reply] : null,
            'error' => $turn->status === TurnStatus::Failed ? $turn->error : null,
            'finished_at' => now(),
        ]);
    }
}
