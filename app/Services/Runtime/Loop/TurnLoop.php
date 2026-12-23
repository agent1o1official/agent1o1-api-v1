<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use App\Actions\Approvals\CloseApprovals;
use App\Actions\Artifacts\LinkFilesToSession;
use App\Actions\Runtime\SettleTurnRun;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\SubagentTaskStatus;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnChanged;
use App\Events\Runtime\TurnFinished;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runtime\TurnNotCancellable;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Approvals\Approval;
use App\Models\Runtime\Session;
use App\Models\Runtime\SubagentTask;
use App\Models\Runtime\Turn;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything done to a session's turns: send a message (it runs now, or waits behind the running turn), start the next waiting one, and stop.
 *
 * One turn holds a session at a time; the turn itself runs in RunTurnJob.
 */
final readonly class TurnLoop
{
    private const int TITLE_LENGTH = 60;

    public function __construct(
        private CreditGate $creditGate,
        private SessionHosts $hosts,
        private CloseApprovals $closeApprovals,
        private SettleTurnRun $settleRun,
        private LinkFilesToSession $linkFiles,
    ) {}

    /**
     * Send a member's message, getting its turn; a turn made for a run settles that run when it finishes.
     *
     * @param  list<string>  $attachments  artifact ids the model reads with the message
     * @param  ?array<string, mixed>  $meta  what the host wants to remember with the message
     * @param  bool  $keepsPaused  queue behind a turn awaiting approval instead of withdrawing what it asked for
     *
     * @throws InsufficientCredits
     */
    public function send(Session $session, string $content, ?string $runId = null, array $attachments = [], ?array $meta = null, bool $keepsPaused = false): Turn
    {
        $this->creditGate->assertCanSpend($session->workspace, countHolds: false);

        if (! $keepsPaused) {
            $this->abandonPaused($session);
        }

        /** @var Turn $turn */
        $turn = Cache::lock("runtime-session:{$session->id}", 10)->block(5, fn (): Turn => DB::transaction(function () use ($session, $content, $runId, $attachments, $meta): Turn {
            $busy = $session->inFlightTurn() instanceof Turn || $session->turns()->whereIn('status', [TurnStatus::Waiting, TurnStatus::AwaitingApproval])->exists();
            $message = $session->messages()->create(['role' => MessageRole::User, 'content' => $content, 'attachments' => $attachments === [] ? null : $attachments, 'meta' => $meta]);
            $this->linkFiles->handle($session->workspace_id, $session->id, $session->user_id, $attachments);
            $turn = $session->turns()->create(['run_id' => $runId, 'user_message_id' => $message->id, 'status' => $busy ? TurnStatus::Waiting : TurnStatus::Queued]);
            $message->forceFill(['turn_id' => $turn->id])->save();
            $session->forceFill(['title' => $session->title ?? Str::limit(Str::squish($content), self::TITLE_LENGTH), 'last_activity_at' => now()])->save();

            return $turn;
        }));

        $this->changed($turn);

        if ($turn->status === TurnStatus::Queued) {
            dispatch(new RunTurnJob($turn->id));
        } else {
            $this->startNext($session);
        }

        return $turn->refresh();
    }

    /** Start the oldest waiting turn once nothing holds the session. */
    public function startNext(Session $session): ?Turn
    {
        /** @var ?Turn $turn */
        $turn = Cache::lock("runtime-session:{$session->id}", 10)->block(5, function () use ($session): ?Turn {
            if ($session->inFlightTurn() instanceof Turn || $session->turns()->where('status', TurnStatus::AwaitingApproval)->exists()) {
                return null;
            }

            $next = $session->turns()->where('status', TurnStatus::Waiting)->oldest()->oldest('id')->first();
            $next?->forceFill(['status' => TurnStatus::Queued])->save();

            return $next;
        });

        if ($turn instanceof Turn) {
            $this->changed($turn);
            dispatch(new RunTurnJob($turn->id));
        }

        return $turn;
    }

    /**
     * Stop a turn: a waiting, queued or paused one at once, a running one at its next check; turns waiting behind it are dropped too, and so is the work its session handed to sub-agents.
     *
     * @throws TurnNotCancellable
     */
    public function cancel(Turn $turn): Turn
    {
        if ($turn->status->isFinished()) {
            throw new TurnNotCancellable;
        }

        $turn->forceFill(['cancel_requested_at' => now()])->save();

        $closed = Turn::query()
            ->where('session_id', $turn->session_id)
            ->where(fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereKey($turn->id)->whereIn('status', [TurnStatus::Queued, TurnStatus::AwaitingApproval]))->orWhere('status', TurnStatus::Waiting))
            ->get();

        foreach ($closed as $stopped) {
            $this->withdraw($stopped, 'The person stopped it.');
            $stopped->forceFill(['status' => TurnStatus::Cancelled, 'cancel_requested_at' => now(), 'finished_at' => now()])->save();
            $this->changed($stopped);
            event(new TurnFinished($stopped));
        }

        // Dropping a message that was only waiting leaves the running turn, and its sub-agents, alone.
        if ($turn->status !== TurnStatus::Waiting) {
            $this->cancelSubagents($turn->session_id);
        }

        return $turn->refresh();
    }

    /** Stop what sub-agents are still doing for a session, so nothing keeps acting or spending after it was stopped. */
    private function cancelSubagents(string $sessionId): void
    {
        $turns = Turn::query()
            ->whereIn('session_id', Session::query()->where('parent_session_id', $sessionId)->select('id'))
            ->whereIn('status', [TurnStatus::Waiting, TurnStatus::Queued, TurnStatus::Running, TurnStatus::AwaitingApproval])
            ->whereNull('cancel_requested_at')
            ->get();

        foreach ($turns as $turn) {
            $this->cancel($turn);
        }

        // A running child settles its own task when it stops; the others never run again, so their tasks end here.
        SubagentTask::query()
            ->where('parent_session_id', $sessionId)
            ->whereIn('status', [SubagentTaskStatus::Running, SubagentTaskStatus::AwaitingApproval])
            ->whereNotIn('session_id', Turn::query()->where('status', TurnStatus::Running)->select('session_id'))
            ->update(['status' => SubagentTaskStatus::Failed, 'error' => 'The person stopped it.', 'finished_at' => now(), 'updated_at' => now()]);
    }

    /** Close a paused turn with the outcomes of its decisions, and answer them in a new turn. */
    public function continueAfterDecisions(Turn $paused, string $outcomes): ?Turn
    {
        if (Turn::query()->whereKey($paused->id)->where('status', TurnStatus::AwaitingApproval)->update(['status' => TurnStatus::Completed, 'finished_at' => now(), 'updated_at' => now()]) !== 1) {
            return null;
        }

        $this->changed($paused->refresh());

        return $this->sendDecisions($paused->session, $outcomes, $paused->run_id);
    }

    /** Tell the model the outcomes of decisions in a turn of their own, behind any turn in flight but ahead of messages still waiting. */
    public function sendDecisions(Session $session, string $outcomes, ?string $runId = null): Turn
    {
        /** @var Turn $turn */
        $turn = Cache::lock("runtime-session:{$session->id}", 10)->block(5, fn (): Turn => DB::transaction(function () use ($session, $outcomes, $runId): Turn {
            $busy = $session->inFlightTurn() instanceof Turn;
            $message = $session->messages()->create(['role' => MessageRole::Decision, 'content' => $outcomes]);
            $turn = $session->turns()->create(['run_id' => $runId, 'user_message_id' => $message->id, 'status' => $busy ? TurnStatus::Waiting : TurnStatus::Queued]);
            $message->forceFill(['turn_id' => $turn->id])->save();

            return $turn;
        }));

        $this->changed($turn);

        if ($turn->status === TurnStatus::Queued) {
            dispatch(new RunTurnJob($turn->id));
        }

        return $turn;
    }

    /** Withdraw what a turn was still asking for, so nobody approves something that can no longer run. */
    public function withdraw(Turn $turn, string $note): void
    {
        $turn->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->update(['status' => ToolCallStatus::Expired, 'finished_at' => now(), 'updated_at' => now()]);
        $this->closeApprovals->handle(Approval::query()->whereIn('id', $turn->toolCalls()->whereNotNull('approval_id')->select('approval_id')), ApprovalStatus::Withdrawn, $note);
    }

    /** Start the waiting turns nothing holds back, getting how many; a safety net for one that was missed. */
    public function startMissed(): int
    {
        $sessions = Session::query()->whereIn('id', Turn::query()->where('status', TurnStatus::Waiting)->select('session_id'))->get();

        return $sessions->filter(fn (Session $session): bool => $this->startNext($session) instanceof Turn)->count();
    }

    /** Close the session's paused turns when the member moves on, withdrawing what they were still waiting on; one already decided is left to be resumed. */
    private function abandonPaused(Session $session): void
    {
        foreach ($session->turns()->with('session')->where('status', TurnStatus::AwaitingApproval)->get() as $paused) {
            // A paused turn whose calls are all decided is about to be resumed; closing it would drop an action the person approved.
            if (! $paused->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->exists()) {
                continue;
            }

            $this->withdraw($paused, 'The person moved on before deciding.');
            $paused->forceFill(['status' => TurnStatus::Completed, 'finished_at' => now()])->save();
            $this->changed($paused);
            $this->settleRun->handle($paused);
        }
    }

    /** Tell the host's channels the turn changed. */
    public function changed(Turn $turn): void
    {
        $turn->loadMissing('session');

        event(new TurnChanged($turn, $this->hosts->for($turn->session)));
    }
}
