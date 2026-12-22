<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Data\Triggers\IncomingEvent;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\InsufficientCredits;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\ConditionEvaluator;
use App\Services\Notifications\MaintenanceWindow;
use App\Services\Runs\WorkflowRunSlots;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Take in every event a trigger gets, from a webhook, schedule, poll or "Run now", and decide whether it runs.
 *
 * Intake is fast: a few indexed queries and one insert. What stops an event
 * is recorded on it; one that passes is queued for FireTriggerEventJob.
 */
final readonly class TriggerIntake
{
    public function __construct(
        private TriggerTargets $targets,
        private TriggerBreaker $breaker,
        private CreditGate $creditGate,
        private WorkflowRunSlots $slots,
        private MaintenanceWindow $maintenance,
    ) {}

    /** Get a delivery id as it is stored: one too long for its column is hashed. */
    public static function deliveryKey(string $deliveryId): string
    {
        return mb_strlen($deliveryId) <= 255 ? $deliveryId : 'sha256:'.hash('sha256', $deliveryId);
    }

    /** Record the event and queue it, unless the trigger is off, it is a redelivery, the filters or target refuse it, the app is in maintenance, or the workspace can't run it. */
    public function receive(Trigger $trigger, IncomingEvent $incoming): TriggerEvent
    {
        $manual = $incoming->source === TriggerType::Manual;

        if ($incoming->deliveryId !== null) {
            $incoming = new IncomingEvent($incoming->source, $incoming->payload, self::deliveryKey($incoming->deliveryId), $incoming->snippet, $incoming->headers);
        }

        if (! $trigger->is_active) {
            return $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, 'Trigger is inactive.');
        }

        if ($incoming->deliveryId !== null && ($duplicate = $this->duplicateOf($trigger, $incoming->deliveryId)) instanceof TriggerEvent) {
            return $duplicate;
        }

        if (! $this->matchesFilters($trigger, $incoming)) {
            return $this->settle($trigger, $incoming, TriggerEventStatus::Ignored);
        }

        if (! $this->targets->canRun($trigger)) {
            return $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, 'Target is not runnable.');
        }

        if ($trigger->workspaceIsClosed()) {
            return $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, 'The workspace is suspended.');
        }

        if (! $manual && $this->maintenance->isOpen()) {
            return $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, 'Skipped: the app is in maintenance.');
        }

        if (! $this->hasCredits($trigger)) {
            return $this->skip($trigger, $incoming, 'The workspace is out of credits.');
        }

        if (! $manual && ($trigger->config['if_already_running'] ?? 'queue') === 'skip' && $this->targets->isAlreadyRunning($trigger)) {
            return $this->skip($trigger, $incoming, 'The previous run was still going.');
        }

        $held = ! $manual && $this->holdsEvents($trigger);

        if (! $held && ! $manual && $this->tripsStormDetector($trigger)) {
            $this->breaker->recordStorm($trigger);

            return $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, "Switched off: more than {$trigger->stormLimit()} events arrived in a minute.");
        }

        try {
            $event = $this->store($trigger, $incoming, $held ? TriggerEventStatus::Held : TriggerEventStatus::Queued);
        } catch (UniqueConstraintViolationException $e) {
            return $this->duplicateOf($trigger, (string) $incoming->deliveryId) ?? throw $e;
        }

        if (! $held) {
            dispatch(new FireTriggerEventJob($event));
        }

        return $event;
    }

    /**
     * Record an item a polling trigger's first poll found already there, so later polls treat it as seen.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordBaseline(Trigger $trigger, array $payload, string $deliveryId): TriggerEvent
    {
        return $this->settle($trigger, new IncomingEvent(TriggerType::Polling, $payload, self::deliveryKey($deliveryId)), TriggerEventStatus::Ignored, 'Existed before the trigger was turned on.');
    }

    /** Record a request that failed authentication, without its delivery id so a forged copy can't block the genuine one. */
    public function reject(Trigger $trigger, IncomingEvent $incoming, string $reason): TriggerEvent
    {
        return $this->store($trigger, new IncomingEvent($incoming->source, $incoming->payload, null, $incoming->snippet, $incoming->headers), TriggerEventStatus::Rejected, $reason);
    }

    /** Determine whether the trigger keeps events back to run them together, for a window or until quiet. */
    public function holdsEvents(Trigger $trigger): bool
    {
        return Cast::int($trigger->config['batch_seconds'] ?? 0) > 0 || Cast::int($trigger->config['debounce_seconds'] ?? 0) > 0;
    }

    /** Determine whether the trigger's held events are due: the window passed, it went quiet, or it waited the longest allowed. */
    public function heldWindowIsOver(Trigger $trigger): bool
    {
        $oldest = $trigger->events()->where('status', TriggerEventStatus::Held)->min('created_at');
        $newest = $trigger->events()->where('status', TriggerEventStatus::Held)->max('created_at');

        if (! is_string($oldest) || ! is_string($newest)) {
            return false;
        }

        $debounce = max(0, Cast::int($trigger->config['debounce_seconds'] ?? 0));

        if ($debounce > 0) {
            return Date::parse($newest)->lte(now()->subSeconds($debounce))
                || Date::parse($oldest)->lte(now()->subSeconds(max($debounce, config()->integer('triggers.debounce.max_wait_seconds'))));
        }

        return Date::parse($oldest)->lte(now()->subSeconds(max(0, Cast::int($trigger->config['batch_seconds'] ?? 0))));
    }

    /** Run up to 500 held events as one event carrying all their payloads. */
    public function flushHeld(Trigger $trigger): ?TriggerEvent
    {
        $combined = DB::transaction(function () use ($trigger): ?TriggerEvent {
            $held = $trigger->events()->where('status', TriggerEventStatus::Held)->oldest()->orderBy('id')->limit(500)->lockForUpdate()->get();
            $first = $held->first();
            $last = $held->last();

            if (! $first instanceof TriggerEvent || ! $last instanceof TriggerEvent) {
                return null;
            }

            $combined = TriggerEvent::query()->create([
                'trigger_id' => $trigger->id,
                'source' => $first->source,
                'status' => TriggerEventStatus::Queued,
                'payload' => [
                    'count' => $held->count(),
                    'first_at' => $first->created_at?->toIso8601String(),
                    'last_at' => $last->created_at?->toIso8601String(),
                    'latest' => $last->payload,
                    'items' => $held->pluck('payload')->all(),
                ],
                'delivery_id' => 'batch:'.Str::uuid(),
            ]);

            TriggerEvent::query()->whereKey($held->modelKeys())->update(['status' => TriggerEventStatus::Batched, 'processed_at' => now()]);

            return $combined;
        });

        if ($combined instanceof TriggerEvent) {
            dispatch(new FireTriggerEventJob($combined));
        }

        return $combined;
    }

    /** Determine whether starting another run would pass the trigger's or the workspace's concurrency cap. */
    public function atConcurrencyLimit(Trigger $trigger): bool
    {
        $triggerCap = Cast::int($trigger->config['max_concurrent_runs'] ?? 0);

        if ($triggerCap > 0 && $this->targets->activeRuns($trigger) >= $triggerCap) {
            return true;
        }

        if ($trigger->target_type === Run::WORKFLOW_RUNNABLE && $this->slots->atLimit($trigger->workspace)) {
            return true;
        }

        $workspaceCap = config()->integer('triggers.max_concurrent_runs_per_workspace');

        return $workspaceCap > 0 && Run::query()
            ->where('workspace_id', $trigger->workspace_id)
            ->whereNull('parent_run_id')
            ->whereIn('status', [RunStatus::Pending, RunStatus::Running])
            ->count() >= $workspaceCap;
    }

    /** Count one more event this minute and say whether it is over the trigger's storm limit. */
    private function tripsStormDetector(Trigger $trigger): bool
    {
        if (! config()->boolean('triggers.storm.enabled')) {
            return false;
        }

        $key = "triggers:storm:{$trigger->id}:".intdiv(now()->getTimestamp(), 60);

        Cache::add($key, 0, 120);

        return Cast::int(Cache::increment($key)) > $trigger->stormLimit();
    }

    /** Determine whether the workspace can pay for another run. */
    private function hasCredits(Trigger $trigger): bool
    {
        try {
            $this->creditGate->assertCanSpend($trigger->workspace);
        } catch (InsufficientCredits) {
            return false;
        }

        return true;
    }

    /** Determine whether the event passes every one of the trigger's "Only run when" conditions; one that can't be evaluated holds it back. */
    private function matchesFilters(Trigger $trigger, IncomingEvent $incoming): bool
    {
        foreach (Cast::rows($trigger->config['filters'] ?? []) as $filter) {
            $subject = ($filter['source'] ?? 'payload') === 'header' ? $incoming->headers : $incoming->payload;

            try {
                $matches = ConditionEvaluator::matches(data_get($subject, Cast::string($filter['path'] ?? '')), Cast::string($filter['operator'] ?? 'equals') ?: 'equals', $filter['value'] ?? null);
            } catch (InvalidArgumentException) {
                $matches = false;
            }

            if (! $matches) {
                return false;
            }
        }

        return true;
    }

    /** Record a dropped event and count it toward the skip streak, unless it is a redelivery. */
    private function skip(Trigger $trigger, IncomingEvent $incoming, string $reason): TriggerEvent
    {
        $event = $this->settle($trigger, $incoming, TriggerEventStatus::Skipped, $reason);

        if ($event->wasRecentlyCreated) {
            $this->breaker->recordSkip($trigger);
        }

        return $event;
    }

    /** Record an event that ends at intake, keeping its delivery id so a redelivery is still recognised. */
    private function settle(Trigger $trigger, IncomingEvent $incoming, TriggerEventStatus $status, ?string $error = null): TriggerEvent
    {
        try {
            return $this->store($trigger, $incoming, $status, $error);
        } catch (UniqueConstraintViolationException $e) {
            return $this->duplicateOf($trigger, (string) $incoming->deliveryId) ?? throw $e;
        }
    }

    /** Insert the event, keeping only the allowed headers. */
    private function store(Trigger $trigger, IncomingEvent $incoming, TriggerEventStatus $status, ?string $error = null): TriggerEvent
    {
        $allowed = array_map(strtolower(...), Cast::strings(config()->array('triggers.allowed_headers')));

        return DB::transaction(fn (): TriggerEvent => TriggerEvent::query()->create([
            'trigger_id' => $trigger->id,
            'source' => $incoming->source,
            'status' => $status,
            'payload' => $incoming->payload,
            'payload_snippet' => $incoming->snippet,
            'headers' => array_filter($incoming->headers, fn (string $key): bool => in_array(strtolower($key), $allowed, true), ARRAY_FILTER_USE_KEY),
            'delivery_id' => $incoming->deliveryId,
            'error' => $error,
            'processed_at' => $status->isTerminal() && $status !== TriggerEventStatus::Held ? now() : null,
        ]));
    }

    /** Get the event already recorded under the delivery id, counting the redelivery. */
    private function duplicateOf(Trigger $trigger, string $deliveryId): ?TriggerEvent
    {
        $existing = TriggerEvent::query()->where('trigger_id', $trigger->id)->where('delivery_id', $deliveryId)->first();

        $existing?->increment('duplicate_count');

        return $existing;
    }
}
