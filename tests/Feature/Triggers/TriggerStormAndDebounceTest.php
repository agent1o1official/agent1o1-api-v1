<?php

declare(strict_types=1);

use App\Actions\Triggers\UpdateTrigger;
use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerIntake;
use App\Services\Triggers\TriggerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * A webhook trigger with the given config.
 *
 * @param  array<string, mixed>  $config
 */
function burstTrigger(array $config = []): Trigger
{
    Queue::fake([FireTriggerEventJob::class]);
    Cache::flush();

    $workspace = Workspace::factory()->create();

    return webhookTrigger($workspace, ['config' => $config]);
}

describe('waiting for quiet (debounce)', function (): void {
    it('holds events and runs them once nothing new has arrived for the wait', function (): void {
        $trigger = burstTrigger(['debounce_seconds' => 30]);
        $service = resolve(TriggerIntake::class);

        $first = $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 1], 'a'));
        $this->travel(20)->seconds();
        $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 2], 'b'));

        // 40s after the first, but only 20s after the newest: still waiting.
        $this->travel(20)->seconds();
        expect($first->status)->toBe(TriggerEventStatus::Held)
            ->and($service->heldWindowIsOver($trigger))->toBeFalse();
        Queue::assertNothingPushed();

        $this->travel(11)->seconds();
        expect($service->heldWindowIsOver($trigger))->toBeTrue();

        $combined = $service->flushHeld($trigger);

        expect($combined->payload['count'])->toBe(2)
            ->and($combined->payload['latest'])->toBe(['n' => 2])
            ->and($combined->payload['items'])->toBe([['n' => 1], ['n' => 2]]);
        Queue::assertPushed(FireTriggerEventJob::class, 1);
    });

    it('runs anyway once the oldest event has waited the longest a trigger may be held', function (): void {
        config(['triggers.debounce.max_wait_seconds' => 120]);
        $trigger = burstTrigger(['debounce_seconds' => 30]);
        $service = resolve(TriggerIntake::class);

        // A source that never goes quiet: an event every 20 seconds.
        foreach (range(1, 7) as $n) {
            $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "e{$n}"));
            $this->travel(20)->seconds();
        }

        expect($service->heldWindowIsOver($trigger))->toBeTrue();
    });

    it('is flushed by the scheduled command only when the quiet period is over', function (): void {
        $trigger = burstTrigger(['debounce_seconds' => 60]);
        resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 1], 'a'));

        $this->travel(30)->seconds();
        $this->artisan('triggers:flush-batches')->assertSuccessful();
        expect($trigger->events()->where('status', TriggerEventStatus::Held)->count())->toBe(1);

        $this->travel(31)->seconds();
        $this->artisan('triggers:flush-batches')->assertSuccessful();
        expect($trigger->events()->where('status', TriggerEventStatus::Held)->count())->toBe(0)
            ->and($trigger->events()->where('status', TriggerEventStatus::Queued)->count())->toBe(1);
    });

    it('never holds a Run now', function (): void {
        $trigger = burstTrigger(['debounce_seconds' => 60]);

        $event = resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Manual, ['n' => 1]));

        expect($event->status)->toBe(TriggerEventStatus::Queued);
    });

    it('flushes what is held at once when the trigger stops waiting', function (): void {
        $trigger = burstTrigger(['debounce_seconds' => 60]);
        resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 1], 'a'));

        $trigger->update(['config' => []]);

        expect(resolve(TriggerIntake::class)->heldWindowIsOver($trigger->fresh()))->toBeTrue();
    });

    it('refuses to publish a trigger that both groups and waits', function (): void {
        $workspace = Workspace::factory()->create();
        $workflow = appWorkflow($workspace);

        expect(fn () => publishAppGraph($workflow, ['nodes' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['batch_seconds' => 30, 'debounce_seconds' => 30]]], 'edges' => []]))->toThrow(WorkflowInvalid::class);
    });

    it('carries the wait from a published trigger node onto its row', function (): void {
        $workspace = Workspace::factory()->create();
        $workflow = appWorkflow($workspace);

        publishAppGraph($workflow, ['nodes' => [['key' => 'hook', 'type' => 'webhook_trigger', 'config' => ['debounce_seconds' => 45, 'storm_limit' => 50]]], 'edges' => []]);

        $trigger = Trigger::query()->where('target_id', $workflow->id)->sole();

        expect($trigger->config['debounce_seconds'])->toBe(45)
            ->and($trigger->config['storm_limit'])->toBe(50);
    });
});

describe('storm detector', function (): void {
    it('switches a trigger off when too many events arrive in a minute, and says why', function (): void {
        config(['triggers.storm.max_events_per_minute' => 3]);
        $trigger = burstTrigger();
        $service = resolve(TriggerIntake::class);

        foreach (range(1, 3) as $n) {
            expect($service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "e{$n}"))->status)->toBe(TriggerEventStatus::Queued);
        }

        $tripped = $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 4], 'e4'));

        expect($tripped->status)->toBe(TriggerEventStatus::Skipped)
            ->and($tripped->error)->toContain('more than 3 events')
            ->and($trigger->fresh()->is_active)->toBeFalse()
            ->and($trigger->fresh()->disabled_reason)->toBe(TriggerDisabledReason::Storm);
        Queue::assertPushed(FireTriggerEventJob::class, 3);

        // The rest of the flood is dropped at the door.
        expect($service->receive($trigger->fresh(), new IncomingEvent(TriggerType::Webhook, ['n' => 5], 'e5'))->error)->toBe('Trigger is inactive.');
        expect(resolve(TriggerStatus::class)->for($trigger->fresh())['state'])->toBe('off_storm');
    });

    it('uses the trigger\'s own limit, not below ten', function (): void {
        $trigger = burstTrigger(['storm_limit' => 1]);

        expect($trigger->stormLimit())->toBe(10);

        $service = resolve(TriggerIntake::class);

        foreach (range(1, 10) as $n) {
            $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "e{$n}"));
        }

        expect($trigger->fresh()->is_active)->toBeTrue();

        $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 11], 'e11'));

        expect($trigger->fresh()->is_active)->toBeFalse();
    });

    it('starts counting afresh each minute', function (): void {
        config(['triggers.storm.max_events_per_minute' => 3]);
        $trigger = burstTrigger();
        $service = resolve(TriggerIntake::class);

        foreach (range(1, 3) as $n) {
            $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "a{$n}"));
        }

        $this->travel(61)->seconds();

        foreach (range(1, 3) as $n) {
            $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "b{$n}"));
        }

        expect($trigger->fresh()->is_active)->toBeTrue();
    });

    it('does not count Run now, held events or filtered events', function (): void {
        config(['triggers.storm.max_events_per_minute' => 2]);
        $service = resolve(TriggerIntake::class);

        $manual = burstTrigger();
        foreach (range(1, 5) as $n) {
            $service->receive($manual, new IncomingEvent(TriggerType::Manual, ['n' => $n]));
        }

        $grouping = burstTrigger(['batch_seconds' => 60]);
        foreach (range(1, 5) as $n) {
            $service->receive($grouping, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "g{$n}"));
        }

        $filtered = burstTrigger(['filters' => [['path' => 'action', 'operator' => 'equals', 'value' => 'opened']]]);
        foreach (range(1, 5) as $n) {
            $service->receive($filtered, new IncomingEvent(TriggerType::Webhook, ['action' => 'closed'], "f{$n}"));
        }

        expect($manual->fresh()->is_active)->toBeTrue()
            ->and($grouping->fresh()->is_active)->toBeTrue()
            ->and($filtered->fresh()->is_active)->toBeTrue();
    });

    it('can be switched off', function (): void {
        config(['triggers.storm.enabled' => false, 'triggers.storm.max_events_per_minute' => 1]);
        $trigger = burstTrigger();

        foreach (range(1, 5) as $n) {
            resolve(TriggerIntake::class)->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => $n], "e{$n}"));
        }

        expect($trigger->fresh()->is_active)->toBeTrue();
    });

    it('forgets why it was off once switched back on', function (): void {
        config(['triggers.storm.max_events_per_minute' => 1]);
        $trigger = burstTrigger();
        $service = resolve(TriggerIntake::class);

        $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 1], 'a'));
        $service->receive($trigger, new IncomingEvent(TriggerType::Webhook, ['n' => 2], 'b'));
        expect($trigger->fresh()->disabled_reason)->toBe(TriggerDisabledReason::Storm);

        resolve(UpdateTrigger::class)->handle($trigger->fresh(), ['is_active' => true]);

        expect($trigger->fresh()->is_active)->toBeTrue()
            ->and($trigger->fresh()->disabled_reason)->toBeNull();
    });
});
