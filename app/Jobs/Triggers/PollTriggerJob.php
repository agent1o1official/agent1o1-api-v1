<?php

declare(strict_types=1);

namespace App\Jobs\Triggers;

use App\Data\Triggers\IncomingEvent;
use App\Data\Triggers\PolledItems;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Models\Triggers\Trigger;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Notifications\MaintenanceWindow;
use App\Services\Triggers\PollReader;
use App\Services\Triggers\TriggerBreaker;
use App\Services\Triggers\TriggerIntake;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Look at a polling trigger's source once and hand each new item to intake.
 *
 * The first poll only takes a baseline, so switching a trigger on doesn't
 * start a run per item already there. One poll per trigger runs at a time,
 * so copies can't race on its cursor.
 */
#[Tries(1)]
final class PollTriggerJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** The seconds a poll holds its trigger's lock if its worker dies. */
    public int $uniqueFor;

    /** The seconds it may run. */
    public int $timeout;

    public function __construct(
        public Trigger $trigger,
    ) {
        $lane = config('queue.lanes.triggers');
        $this->onQueue(is_string($lane) ? $lane : null);
        $this->uniqueFor = config()->integer('triggers.poll_lock_seconds');
        $this->timeout = config()->integer('triggers.poll_timeout_seconds');
    }

    /** Get the cache key that says push asked this trigger to poll. */
    public static function pokeKey(Trigger $trigger): string
    {
        return "triggers:poke:{$trigger->id}";
    }

    /** Get the key that keeps one poll per trigger. */
    public function uniqueId(): string
    {
        return $this->trigger->id;
    }

    /** Read the items, skip the ones already seen, and queue each new one. */
    public function handle(PollReader $reader, TriggerIntake $intake, TriggerBreaker $breaker, MaintenanceWindow $maintenance): void
    {
        $trigger = $this->trigger->refresh();

        // Intake drops events during maintenance, so what is new then is left to be read afterwards.
        if (! $trigger->is_active || $trigger->workspaceIsClosed() || $maintenance->isOpen()) {
            return;
        }

        $idlePolls = Cast::int($trigger->poll_cursor['idle'] ?? 0);
        $wasPoked = Cache::pull(self::pokeKey($trigger)) === true;

        try {
            $polled = $reader->read($trigger);
        } catch (Throwable $e) {
            $this->recordReadError($breaker, $e);
            $trigger->forceFill(['last_run_at' => now(), 'next_poll_at' => $trigger->nextPollTime($idlePolls)])->save();

            return;
        }

        Cache::forget($this->transientStreakKey());

        $isBaseline = ($trigger->config['start_from'] ?? 'now') !== 'beginning'
            && (($trigger->poll_cursor === null && ! $trigger->events()->exists()) || ($trigger->poll_cursor['rebaseline'] ?? false) === true);
        $unseen = $this->unseen($trigger, $polled);
        // The cap counts only new items, so a long feed can't hide them; a baseline records them all.
        $items = $isBaseline ? $unseen : array_slice($unseen, 0, max(1, config()->integer('triggers.poll_max_items')));
        $newItems = 0;

        foreach ($items as $item) {
            $deliveryId = ($polled->idOf)($item);

            if ($isBaseline) {
                $intake->recordBaseline($trigger, $item, $deliveryId);

                continue;
            }

            try {
                $payload = ($polled->expand)($item);
            } catch (Throwable $e) {
                $this->recordReadError($breaker, $e);

                continue;
            }

            $event = $intake->receive($trigger, new IncomingEvent(TriggerType::Polling, $payload, $deliveryId));

            if ($event->wasRecentlyCreated && $event->status === TriggerEventStatus::Queued) {
                $newItems++;
            }
        }

        $idlePolls = $isBaseline || $newItems > 0 ? 0 : $idlePolls + 1;

        if (! $wasPoked && $newItems > 0 && $trigger->hasWorkingPush()) {
            $trigger->subscription?->forceFill(['status' => SubscriptionStatus::Degraded, 'last_error' => 'Instant delivery missed an event, so this trigger is checking on a timer until it recovers.'])->save();
        }
        // With items left over, the cursor stops at the last one taken, so the rest are asked for again.
        $reached = count($items) < count($unseen) ? $items : $polled->items;
        $last = end($reached);

        $trigger->forceFill([
            'poll_cursor' => array_filter([
                'value' => $last === false ? $trigger->poll_cursor['value'] ?? null : ($polled->cursorOf)($last),
                'idle' => $idlePolls,
                // Leftover items would be lost if the reader moved past them.
                'state' => count($items) < count($unseen) ? $trigger->poll_cursor['state'] ?? null : $polled->nextState,
            ], fn (mixed $value, string $key): bool => $key !== 'state' || $value !== null, ARRAY_FILTER_USE_BOTH),
            'last_run_at' => now(),
            'next_poll_at' => $this->nextPollAt($trigger, $idlePolls, $polled->nextLookAt instanceof CarbonInterface ? CarbonImmutable::instance($polled->nextLookAt) : null),
        ])->save();
    }

    /**
     * Get the items no event was recorded for yet, in the order they were read.
     *
     * @return list<array<string, mixed>>
     */
    private function unseen(Trigger $trigger, PolledItems $polled): array
    {
        $ids = array_map(fn (array $item): string => $this->deliveryId($polled, $item), $polled->items);
        $seen = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            $seen += array_flip(Cast::strings($trigger->events()->whereIn('delivery_id', $chunk)->pluck('delivery_id')->all()));
        }

        return array_values(array_filter($polled->items, fn (array $item): bool => ! isset($seen[$this->deliveryId($polled, $item)])));
    }

    /**
     * Get the key an item's event is recorded under.
     *
     * @param  array<string, mixed>  $item
     */
    private function deliveryId(PolledItems $polled, array $item): string
    {
        return TriggerIntake::deliveryKey(($polled->idOf)($item));
    }

    /** Get when to poll next: now if push asked again meanwhile, else one interval on, or sooner when the source knows when it next has something, never under half a minute. */
    private function nextPollAt(Trigger $trigger, int $idlePolls, ?CarbonImmutable $nextLookAt): CarbonImmutable
    {
        if (Cache::has(self::pokeKey($trigger))) {
            return now();
        }

        $regular = $trigger->nextPollTime($idlePolls);

        if (! $nextLookAt instanceof CarbonImmutable || $nextLookAt->gte($regular)) {
            return $regular;
        }

        return $nextLookAt->max(now()->addSeconds(30));
    }

    /** Count a failed read toward the breaker, unless the source is only having a bad moment, which counts after many in a row. */
    private function recordReadError(TriggerBreaker $breaker, Throwable $exception): void
    {
        if (! $this->isTransient($exception)) {
            Cache::forget($this->transientStreakKey());
            $breaker->recordFailure($this->trigger);

            return;
        }

        Cache::add($this->transientStreakKey(), 0, now()->addDay());
        $streak = Cast::int(Cache::increment($this->transientStreakKey()));

        Log::info('Polling trigger hit a temporary error.', ['trigger_id' => $this->trigger->id, 'streak' => $streak, 'error' => $exception->getMessage()]);

        if ($streak >= max(1, config()->integer('triggers.poll_transient_failures_before_count'))) {
            Cache::forget($this->transientStreakKey());
            $breaker->recordFailure($this->trigger);
        }
    }

    /** Determine whether an error is likely to pass by itself: a dropped connection, a timeout, a rate limit, or a server error. */
    private function isTransient(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return $status >= 500 || in_array($status, [408, 425, 429], true);
        }

        return preg_match('/ratelimited|rate[_ ]limit|timeout|timed out|temporar|unavailable|internal_error|fatal_error/i', $exception->getMessage()) === 1;
    }

    /** Get the cache key counting this trigger's temporary errors in a row. */
    private function transientStreakKey(): string
    {
        return "triggers:poll-transient:{$this->trigger->id}";
    }
}
