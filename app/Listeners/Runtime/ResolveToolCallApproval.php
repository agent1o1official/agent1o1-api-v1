<?php

declare(strict_types=1);

namespace App\Listeners\Runtime;

use App\Enums\Approvals\ApprovalStatus;
use App\Events\Approvals\ApprovalResolved;
use App\Jobs\Runtime\ResumeTurnJob;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Safety\ActionResumer;

/** Record a decision on the tool call it held, and resume the turn once it waits on nothing, or stop it when the person asked to. */
final readonly class ResolveToolCallApproval
{
    public function __construct(private ActionResumer $resumer, private TurnLoop $loop) {}

    /** Handle the event. */
    public function handle(ApprovalResolved $event): void
    {
        $turn = $this->resumer->decide($event->approval);

        if ($this->stops($event)) {
            return;
        }

        if ($turn instanceof Turn) {
            dispatch(new ResumeTurnJob($turn->id));
        }
    }

    /** Stop the turn a rejected call belongs to when the person asked to stop it too. */
    private function stops(ApprovalResolved $event): bool
    {
        $approval = $event->approval;

        if ($approval->status !== ApprovalStatus::Rejected || ! $approval->stop_requested || ! $approval->subject instanceof ToolCall) {
            return false;
        }

        $turn = Turn::query()->find($approval->subject->turn_id);

        if ($turn instanceof Turn && ! $turn->status->isFinished()) {
            $this->loop->cancel($turn);
        }

        return true;
    }
}
