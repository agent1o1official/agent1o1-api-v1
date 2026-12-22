<?php

declare(strict_types=1);

namespace App\Jobs\Triggers;

use App\Enums\Triggers\TriggerEventStatus;
use App\Models\Runs\Run;
use App\Models\Triggers\TriggerEvent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerBreaker;
use App\Services\Triggers\TriggerIntake;
use App\Services\Triggers\TriggerTargets;
use DateTimeInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Start the run for one queued trigger event.
 *
 * Safe to dispatch twice: only one worker can claim the event. A trigger over
 * a concurrency cap or its runs-per-minute waits and tries again; when the
 * retries run out the event fails and counts toward the trigger's breaker.
 */
final class FireTriggerEventJob implements ShouldQueue
{
    use Queueable;

    /** The exceptions it may throw before it gives up; a busy lock alone never uses them up. */
    public int $maxExceptions;

    /** The seconds it may run. */
    public int $timeout;

    public function __construct(
        public TriggerEvent $event,
    ) {
        $lane = config('queue.lanes.triggers');
        $this->onQueue(is_string($lane) ? $lane : null);
        $this->maxExceptions = config()->integer('triggers.fire_max_exceptions');
        $this->timeout = config()->integer('triggers.fire_timeout_seconds');
    }

    /**
     * Let one worker at a time hold the event.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithoutOverlapping($this->event->id)
            ->releaseAfter(config()->integer('triggers.fire_lock.release_after_seconds'))
            ->expireAfter(config()->integer('triggers.fire_lock.expire_after_seconds'))];
    }

    /**
     * Get the seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return array_map(Cast::int(...), array_values(config()->array('triggers.fire_backoff_seconds')));
    }

    /** Keep trying for an hour, since waiting on a cap puts it back on the queue. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    /**
     * Claim the event and start its run.
     *
     * The limits are checked, the event claimed and the run started under one lock for the workspace, so two events
     * of one trigger can't both see room that only one of them may take.
     */
    public function handle(TriggerIntake $intake, TriggerTargets $targets, TriggerBreaker $breaker): void
    {
        try {
            Cache::lock("trigger-capacity:{$this->event->trigger->workspace_id}", config()->integer('triggers.capacity_lock.expire_after_seconds'))
                ->block(config()->integer('triggers.capacity_lock.wait_seconds'), fn () => $this->fire($intake, $targets, $breaker));
        } catch (LockTimeoutException) {
            $this->wait(config()->integer('triggers.concurrency_release_seconds'));
        }
    }

    /** Check the limits, claim the event and start its run. */
    private function fire(TriggerIntake $intake, TriggerTargets $targets, TriggerBreaker $breaker): void
    {
        $this->event->refresh();
        $trigger = $this->event->trigger;

        if ($this->event->status === TriggerEventStatus::Queued && ! $trigger->workspaceIsClosed() && $intake->atConcurrencyLimit($trigger)) {
            $this->wait(config()->integer('triggers.concurrency_release_seconds'));

            return;
        }

        $perMinute = Cast::int($trigger->config['max_runs_per_minute'] ?? 0);
        $rateKey = "trigger-rate:{$trigger->id}";

        if ($perMinute > 0 && $this->event->status === TriggerEventStatus::Queued && RateLimiter::tooManyAttempts($rateKey, $perMinute)) {
            $this->wait(max(1, RateLimiter::availableIn($rateKey)));

            return;
        }

        if (! $this->event->claim()) {
            return;
        }

        if ($trigger->workspaceIsClosed()) {
            $this->event->finish(TriggerEventStatus::Skipped, 'The workspace is suspended.');

            return;
        }

        if (! $targets->canRun($trigger)) {
            $this->event->finish(TriggerEventStatus::Skipped, 'Target is not runnable any more.');

            return;
        }

        if ($perMinute > 0) {
            RateLimiter::hit($rateKey, 60);
        }

        $this->event->increment('attempts');

        try {
            $started = Run::query()->where('trigger_event_id', $this->event->id)->value('id');
            $this->event->markFired(is_string($started) ? $started : $targets->start($trigger, $this->event->payload ?? [], $this->event->id));
            $breaker->recordSuccess($trigger);
        } catch (Throwable $e) {
            if ($this->event->refresh()->status !== TriggerEventStatus::Fired) {
                $this->event->requeue();
            }

            throw $e;
        }
    }

    /** Put the job back for later, marking the event as waiting so it isn't queued a second time as stuck. */
    private function wait(int $seconds): void
    {
        $this->event->touch();
        $this->release($seconds);
    }

    /** Mark the event failed once retries are spent, counting it toward the breaker if it was ever tried. */
    public function failed(?Throwable $exception): void
    {
        $this->event->refresh();

        if ($this->event->status === TriggerEventStatus::Fired) {
            return;
        }

        $this->event->finish(TriggerEventStatus::Failed, $exception?->getMessage());

        if ($this->event->attempts > 0) {
            resolve(TriggerBreaker::class)->recordFailure($this->event->trigger);
        }
    }
}
