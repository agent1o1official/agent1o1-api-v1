<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnChanged;
use App\Events\Runtime\TurnFinished;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runtime\TurnNotCancellable;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Approvals\Approval;
use App\Models\Runtime\Session;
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
    ) {}

    /**
     * Send a member's message, getting its turn; a turn made for a run settles that run when it finishes.
     *
     * @param  list<string>  $attachments  artifact ids the model reads with the message
     *
     * @throws InsufficientCredits
     */
    public function send(Session $session, string $content, ?string $runId = null, array $attachments = []): Turn
    {
        $this->creditGate->assertCanSpend($session->workspace);

        $this->abandonPaused($session);

        /** @var Turn $turn */
        $turn = Cache::lock("runtime-session:{$session->id}", 10)->block(5, fn (): Turn => DB::transaction(function () use ($session, $content, $runId, $attachments): Turn {
            $busy = $session->inFlightTurn() instanceof Turn || $session->turns()->where('status', TurnStatus::Waiting)->exists();
            $message = $session->messages()->create(['role' => MessageRole::User, 'content' => $content, 'attachments' => $attachments === [] ? null : $attachments]);
            $turn = $session->turns()->create(['run_id' => $runId, 'user_message_id' => $message->id, 'status' => $busy ? TurnStatus::Waiting : TurnStatus::Queued]);
            $message->forceFill(['turn_id' => $turn->id])->save();
            $session->forceFill(['title' => $session->title ?? Str::limit(Str::squish($content), self::TITLE_LENGTH), 'last_activity_at' => now()])->save();

            return $turn;
        }));

        $this->changed($turn);

        if ($turn->status === TurnStatus::Queued) {
            dispatch(new RunTurnJob($turn->id));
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
     * Stop a turn: a waiting, queued or paused one at once, a running one at its next check; turns waiting behind it are dropped too.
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
            $stopped->forceFill(['status' => TurnStatus::Cancelled, 'cancel_requested_at' => now(), 'finished_at' => now()])->save();
            $this->changed($stopped);
            event(new TurnFinished($stopped));
        }

        return $turn->refresh();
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

    /** Tell the model the outcomes of decisions in a turn of their own, queued behind any turn in flight. */
    public function sendDecisions(Session $session, string $outcomes, ?string $runId = null): Turn
    {
        $turn = DB::transaction(function () use ($session, $outcomes, $runId): Turn {
            $busy = $session->inFlightTurn() instanceof Turn || $session->turns()->where('status', TurnStatus::Waiting)->exists();
            $message = $session->messages()->create(['role' => MessageRole::Decision, 'content' => $outcomes]);
            $turn = $session->turns()->create(['run_id' => $runId, 'user_message_id' => $message->id, 'status' => $busy ? TurnStatus::Waiting : TurnStatus::Queued]);
            $message->forceFill(['turn_id' => $turn->id])->save();

            return $turn;
        });

        $this->changed($turn);

        if ($turn->status === TurnStatus::Queued) {
            dispatch(new RunTurnJob($turn->id));
        }

        return $turn;
    }

    /** Close the session's paused turns when the member moves on, withdrawing what they were waiting on. */
    private function abandonPaused(Session $session): void
    {
        foreach ($session->turns()->with('session')->where('status', TurnStatus::AwaitingApproval)->get() as $paused) {
            $paused->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->update(['status' => ToolCallStatus::Expired, 'finished_at' => now(), 'updated_at' => now()]);
            $this->closeApprovals->handle(Approval::query()->whereIn('id', $paused->toolCalls()->whereNotNull('approval_id')->select('approval_id')), ApprovalStatus::Withdrawn, 'The person moved on before deciding.');
            $paused->forceFill(['status' => TurnStatus::Completed, 'finished_at' => now()])->save();
            $this->changed($paused);
        }
    }

    /** Tell the host's channels the turn changed. */
    public function changed(Turn $turn): void
    {
        $turn->loadMissing('session');

        event(new TurnChanged($turn, $this->hosts->for($turn->session)));
    }
}
