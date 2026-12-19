<?php

declare(strict_types=1);

use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeTriggerTarget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(now()->parse('2026-12-14 02:00:00', 'UTC'));
    $this->target = new FakeTriggerTarget;
    resolve(TriggerTargets::class)->register($this->target);
    $this->workspace = Workspace::factory()->create(['timezone' => 'Asia/Kolkata']);
    $this->targetId = (string) Str::uuid();
    $this->target->workspaces[$this->targetId] = $this->workspace->id;
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/triggers";
    Passport::actingAs($this->workspace->owner);
});

/** Make a schedule trigger through the API and get it. */
function schedule(object $test, array $config): Trigger
{
    $id = $test->postJson($test->base, ['target_type' => 'fake_target', 'target_id' => $test->targetId, 'type' => 'schedule', 'config' => $config])->assertCreated()->json('data.trigger.id');

    return Trigger::query()->findOrFail($id);
}

it('fires a cron schedule once per slot in the workspace timezone and moves on', function (): void {
    $trigger = schedule($this, ['cron' => '0 9 * * *']);

    expect($trigger->next_run_at?->toDateTimeString())->toBe('2026-12-14 03:30:00');

    $this->travelTo(now()->parse('2026-12-14 03:30:20', 'UTC'));
    $this->artisan('triggers:run-due')->assertSuccessful();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect(Run::query()->count())->toBe(1)
        ->and($trigger->refresh()->next_run_at?->toDateTimeString())->toBe('2026-12-15 03:30:00')
        ->and($trigger->events()->sole()->delivery_id)->toBe('schedule:2026-12-14 03:30');

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}", ['timezone' => 'UTC'])->assertOk();
    expect($trigger->refresh()->next_run_at?->toDateTimeString())->toBe('2026-12-14 09:00:00');

    $own = schedule($this, ['cron' => '0 9 * * *', 'timezone' => 'America/New_York']);
    expect($own->next_run_at?->toDateTimeString())->toBe('2026-12-14 14:00:00');

    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => 'schedule', 'config' => ['cron' => '0 9 * * *', 'timezone' => 'Mars/Base']])->assertJsonValidationErrors('config.timezone');
});

it('skips a slot missed beyond the catch-up window and switches a one-time schedule off', function (): void {
    $daily = schedule($this, ['cron' => '0 9 * * *']);
    $once = schedule($this, ['run_once_at' => '2026-12-14 09:05']);

    expect($once->next_run_at?->toDateTimeString())->toBe('2026-12-14 03:35:00');

    $this->travelTo(now()->parse('2026-12-14 03:45:00', 'UTC'));
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect($daily->events()->count())->toBe(0)
        ->and($daily->refresh()->next_run_at?->toDateTimeString())->toBe('2026-12-15 03:30:00')
        ->and($once->events()->sole()->status)->toBe(TriggerEventStatus::Fired)
        ->and($once->refresh()->is_active)->toBeFalse()
        ->and($once->next_run_at)->toBeNull();
});

it('puts events stranded in queued or running back on the queue', function (): void {
    $trigger = schedule($this, ['cron' => '0 9 * * *']);
    $stuck = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Schedule, 'status' => TriggerEventStatus::Running, 'payload' => []]);
    $fresh = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Schedule, 'payload' => []]);

    $this->travel(20)->minutes();
    $fresh->touch();
    TriggerEvent::query()->whereKey($fresh->id)->update(['created_at' => now()]);
    $this->artisan('triggers:retry-stuck')->assertSuccessful();

    expect($stuck->refresh()->status)->toBe(TriggerEventStatus::Fired)
        ->and($fresh->refresh()->status)->toBe(TriggerEventStatus::Queued);

    $trigger->forceFill(['is_active' => false])->save();
    $orphan = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Schedule, 'payload' => []]);
    $this->travel(20)->minutes();
    $this->artisan('triggers:retry-stuck')->assertSuccessful();

    expect($orphan->refresh()->status)->toBe(TriggerEventStatus::Skipped);
});
