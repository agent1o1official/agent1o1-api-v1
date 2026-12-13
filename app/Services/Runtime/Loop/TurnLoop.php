<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnChanged;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runtime\TurnNotCancellable;
use App\Jobs\Runtime\RunTurnJob;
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
    ) {}

    /**
     * Send a member's message, getting its turn.
     *
     * @throws InsufficientCredits
     */
    public function send(Session $session, string $content): Turn
    {
        $this->creditGate->assertCanSpend($session->workspace);

        /** @var Turn $turn */
        $turn = Cache::lock("runtime-session:{$session->id}", 10)->block(5, fn (): Turn => DB::transaction(function () use ($session, $content): Turn {
            $busy = $session->inFlightTurn() instanceof Turn || $session->turns()->where('status', TurnStatus::Waiting)->exists();
            $message = $session->messages()->create(['role' => MessageRole::User, 'content' => $content]);
            $turn = $session->turns()->create(['user_message_id' => $message->id, 'status' => $busy ? TurnStatus::Waiting : TurnStatus::Queued]);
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
        }

        return $turn->refresh();
    }

    /** Tell the host's channels the turn changed. */
    public function changed(Turn $turn): void
    {
        $turn->loadMissing('session');

        event(new TurnChanged($turn, $this->hosts->for($turn->session)));
    }
}
