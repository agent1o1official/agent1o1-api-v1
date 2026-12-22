<?php

declare(strict_types=1);

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Runs\RunStatus;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Role;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Notifications\Announcement;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Models\Workspaces\Workspace;
use App\Notifications\Triggers\TriggerDisabled;
use App\Services\Triggers\TriggerBreaker;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeTriggerTarget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->target = new FakeTriggerTarget;
    resolve(TriggerTargets::class)->register($this->target);
    $this->workspace = Workspace::factory()->create();
    $this->targetId = (string) Str::uuid();
    $this->target->workspaces[$this->targetId] = $this->workspace->id;
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/triggers";
    Passport::actingAs($this->workspace->owner);
});

/** Make a trigger through the API and get it. */
function makeTrigger(object $test, array $attributes = []): Trigger
{
    $id = $test->postJson($test->base, ['target_type' => 'fake_target', 'target_id' => $test->targetId, 'type' => 'webhook', ...$attributes])->assertCreated()->json('data.trigger.id');

    return Trigger::query()->findOrFail($id);
}

it('creates triggers only for targets in the workspace, within the plan', function (): void {
    $other = (string) Str::uuid();
    $this->target->workspaces[$other] = Workspace::factory()->create()->id;

    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $other, 'type' => 'webhook'])->assertUnprocessable()->assertJsonValidationErrors('target_id');
    $this->postJson($this->base, ['target_type' => 'no_such_target', 'target_id' => $this->targetId, 'type' => 'webhook'])->assertJsonValidationErrors('target_type');
    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => 'schedule', 'config' => ['cron' => 'nope', 'message' => str_repeat('x', 101)]])->assertJsonValidationErrors(['config.cron', 'config.message']);

    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => 'webhook', 'preset' => 'github.push'])
        ->assertCreated()
        ->assertJsonPath('data.trigger.target_name', 'Fake flow')
        ->assertJsonPath('data.trigger.preset', 'github.push');

    expect(Trigger::query()->sole()->token)->toHaveLength(64);

    config()->set('billing.default_plan', 'free');
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'limits' => ['active_triggers' => 1]]);
    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => 'webhook'])->assertStatus(402);

    $this->getJson($this->base)->assertOk()->assertJsonPath('data.0.stats_24h.fired', 0);
    $this->getJson('/api/v1/catalog/trigger-presets')->assertOk()->assertJsonPath('data.presets.github.0.key', 'github.push');
});

it('fires a run from a webhook once per delivery, honouring filters and the response mode', function (): void {
    $trigger = makeTrigger($this, ['config' => ['filters' => [['path' => 'kind', 'operator' => 'equals', 'value' => 'order']], 'response_mode' => 'wait']]);
    $url = "/api/hooks/{$trigger->token}";

    $this->postJson($url, ['kind' => 'order', 'name' => 'Ana'], ['Idempotency-Key' => 'abc'])
        ->assertOk()
        ->assertJsonPath('status', 'completed')
        ->assertJsonPath('output.echo', 'Ana');
    $this->postJson($url, ['kind' => 'order', 'name' => 'Ana'], ['Idempotency-Key' => 'abc'])->assertOk();
    $this->postJson($url, ['kind' => 'refund'])->assertOk()->assertJsonPath('status', 'ignored');

    expect(Run::query()->count())->toBe(1)
        ->and(TriggerEvent::query()->where('status', TriggerEventStatus::Fired)->sole()->duplicate_count)->toBe(1)
        ->and($trigger->refresh()->last_run_at)->not->toBeNull();

    $this->postJson('/api/hooks/'.str_repeat('a', 64), [])->assertNotFound();
});

it('skips events while the app is read-only for maintenance', function (): void {
    $trigger = makeTrigger($this);
    Announcement::query()->create(['type' => 'maintenance', 'title' => 'Upgrade', 'blocks_writes' => true, 'published_at' => now(), 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);

    $this->postJson("/api/hooks/{$trigger->token}", ['name' => 'Ana'])->assertOk();

    expect(Run::query()->count())->toBe(0)
        ->and(TriggerEvent::query()->sole())
        ->status->toBe(TriggerEventStatus::Skipped)
        ->error->toBe('Skipped: the app is in maintenance.');
});

it('checks webhook secrets and provider signatures, recording rejects', function (): void {
    $header = makeTrigger($this, ['config' => ['authentication' => 'header_token'], 'signing_secret' => 's3cret']);

    $this->postJson("/api/hooks/{$header->token}", ['a' => 1], ['X-Webhook-Token' => 'wrong'])->assertUnauthorized();
    $this->postJson("/api/hooks/{$header->token}", ['a' => 1], ['X-Webhook-Token' => 's3cret'])->assertOk();

    $github = makeTrigger($this, ['preset' => 'github.push', 'signing_secret' => 'gh']);
    $body = json_encode(['ref' => 'main']);
    $signed = fn (string $secret): array => ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, $secret), 'X-GitHub-Delivery' => 'd1', 'Content-Type' => 'application/json'];

    $this->call('POST', "/api/hooks/{$github->token}", [], [], [], $this->transformHeadersToServerVars($signed('bad')), $body)->assertUnauthorized();
    $this->call('POST', "/api/hooks/{$github->token}", [], [], [], $this->transformHeadersToServerVars($signed('gh')), $body)->assertOk();

    expect(TriggerEvent::query()->where('status', TriggerEventStatus::Rejected)->count())->toBe(2)
        ->and(TriggerEvent::query()->where('trigger_id', $github->id)->where('delivery_id', 'd1')->sole()->status)->toBe(TriggerEventStatus::Fired);

    $this->get("/api/hooks/{$header->token}?hub_mode=subscribe&hub_challenge=42&hub_verify_token=s3cret")->assertOk()->assertSee('42');
    config()->set('triggers.max_webhook_body_kb', 1);
    $this->postJson("/api/hooks/{$header->token}", ['big' => str_repeat('x', 2000)], ['X-Webhook-Token' => 's3cret'])->assertStatus(413);
});

it('skips while running, holds and flushes batches, and trips the storm breaker', function (): void {
    $skip = makeTrigger($this, ['config' => ['if_already_running' => 'skip']]);
    Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => $this->targetId, 'status' => RunStatus::Running]);

    $this->postJson("/api/hooks/{$skip->token}", ['x' => 1])->assertOk();
    $this->postJson("{$this->base}/{$skip->id}/run")->assertStatus(409);

    expect($skip->events()->sole()->status)->toBe(TriggerEventStatus::Skipped)
        ->and($skip->refresh()->consecutive_skip_count)->toBe(1);

    Run::query()->update(['status' => RunStatus::Completed]);
    $batch = makeTrigger($this, ['config' => ['batch_seconds' => 60]]);
    $this->postJson("/api/hooks/{$batch->token}", ['n' => 1]);
    $this->postJson("/api/hooks/{$batch->token}", ['n' => 2]);

    $this->artisan('triggers:flush-batches')->assertSuccessful();
    expect($batch->events()->where('status', TriggerEventStatus::Held)->count())->toBe(2);

    $this->travel(2)->minutes();
    $this->artisan('triggers:flush-batches')->assertSuccessful();

    $fired = $batch->events()->where('status', TriggerEventStatus::Fired)->sole();
    expect($fired->payload['count'])->toBe(2)
        ->and($batch->events()->where('status', TriggerEventStatus::Batched)->count())->toBe(2);

    $storm = makeTrigger($this, ['config' => ['storm_limit' => 10]]);
    foreach (range(1, 11) as $i) {
        $this->postJson("/api/hooks/{$storm->token}", ['i' => $i]);
    }

    expect($storm->refresh()->is_active)->toBeFalse()
        ->and($storm->disabled_reason?->value)->toBe('storm');
    Notification::assertSentTo($this->workspace->owner, TriggerDisabled::class);
});

it('fails an event once retries are spent and switches the trigger off after too many', function (): void {
    $trigger = makeTrigger($this, ['config' => ['max_failures' => 2]]);
    $this->target->runnable = true;

    foreach ([1, 2] as $attempt) {
        $event = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Webhook, 'payload' => []]);
        $event->forceFill(['attempts' => 1])->save();
        new FireTriggerEventJob($event)->failed(new RuntimeException('Target exploded.'));
    }

    expect(TriggerEvent::query()->where('status', TriggerEventStatus::Failed)->count())->toBe(2)
        ->and($trigger->refresh()->is_active)->toBeFalse()
        ->and($trigger->disabled_reason?->value)->toBe('failures');

    $this->patchJson("{$this->base}/{$trigger->id}", ['is_active' => true])->assertOk()->assertJsonPath('data.trigger.consecutive_failure_count', 0);
    resolve(TriggerBreaker::class)->recordSuccess($trigger->refresh());

    $this->postJson("{$this->base}/{$trigger->id}/run")->assertStatus(202)->assertJsonPath('data.event.status', 'queued');
    $fired = $trigger->events()->where('status', TriggerEventStatus::Fired)->sole();
    $this->postJson("{$this->base}/{$trigger->id}/events/{$fired->id}/replay")->assertStatus(202);
    $this->getJson("{$this->base}/{$trigger->id}/events?status[]=fired")->assertOk()->assertJsonCount(2, 'data');

    $old = $trigger->token;
    $this->postJson("{$this->base}/{$trigger->id}/rotate-token")->assertOk();
    $this->postJson("/api/hooks/{$old}", [])->assertNotFound();

    $trigger->forceFill(['trigger_node_key' => 'start'])->save();
    $this->deleteJson("{$this->base}/{$trigger->id}")->assertUnprocessable();
    $this->patchJson("{$this->base}/{$trigger->id}", ['config' => []])->assertJsonValidationErrors('config');
});

it('puts an event back when another worker holds the workspace\'s capacity lock, instead of racing it for the last slot', function (): void {
    config()->set('triggers.capacity_lock.wait_seconds', 0);
    $trigger = makeTrigger($this, ['config' => ['max_concurrent_runs' => 1]]);
    $event = TriggerEvent::query()->create(['trigger_id' => $trigger->id, 'source' => TriggerType::Webhook, 'payload' => []]);
    $held = Cache::lock("trigger-capacity:{$this->workspace->id}", 30);
    expect($held->get())->toBeTrue();

    $job = new FireTriggerEventJob($event)->withFakeQueueInteractions();
    app()->call($job->handle(...));

    $job->assertReleased();
    expect($event->refresh()->status)->toBe(TriggerEventStatus::Queued);

    $held->release();
    $retry = new FireTriggerEventJob($event)->withFakeQueueInteractions();
    app()->call($retry->handle(...));

    expect($event->refresh()->status)->toBe(TriggerEventStatus::Fired);
});

it('shows a webhook URL only to members who manage triggers', function (): void {
    $trigger = makeTrigger($this);
    $viewer = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $viewer->id, 'role' => Role::Viewer, 'joined_at' => now()]);
    Passport::actingAs($viewer);

    $this->getJson($this->base)
        ->assertOk()
        ->assertJsonPath('data.0.id', $trigger->id)
        ->assertJsonMissingPath('data.0.token')
        ->assertJsonMissingPath('data.0.webhook_url');
});

it('keeps someone else\'s private account where it was pointed', function (string $key, string $value): void {
    $owner = $this->workspace->owner;
    $account = connectAccount('http', ['api_key' => 'secret'], $this->workspace);
    $account->update(['scope' => ConnectorCredentialScope::Personal, 'created_by' => $owner->id]);
    $config = ['url' => 'https://8.8.8.8/items', 'method' => 'GET', 'cursor_param' => 'since'];
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => TriggerType::Polling, 'config' => $config, 'credential_id' => $account->id, 'is_active' => true, 'created_by' => $owner->id]);
    Passport::actingAs(workspaceMember($this->workspace, Role::Admin));

    $this->patchJson("{$this->base}/{$trigger->id}", ['config' => [...$config, $key => $value]])->assertUnprocessable()->assertJsonValidationErrors('credential_id');

    expect($trigger->refresh()->config)->toEqualCanonicalizing($config);
})->with([
    'another address' => ['url', 'https://1.1.1.1/items'],
    'another method' => ['method', 'POST'],
    'another query parameter' => ['cursor_param', 'delete'],
    'another node' => ['node_type', 'gmail_send_email'],
]);

it('takes a delivery whose id and body are longer and stranger than the columns allow', function (): void {
    $trigger = makeTrigger($this);
    $url = "/api/hooks/{$trigger->token}";
    $preset = makeTrigger($this, ['preset' => 'github.push', 'signing_secret' => 'gh']);
    $body = json_encode(['ref' => 'main']);
    $headers = ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'gh'), 'X-GitHub-Delivery' => str_repeat('d', 400), 'Content-Type' => 'application/json'];

    $this->call('POST', "/api/hooks/{$preset->token}", [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
    $this->call('POST', "/api/hooks/{$preset->token}", [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
    $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars(['Content-Type' => 'application/octet-stream']), "\xB1\x31")->assertOk();

    expect($preset->events()->sole()->delivery_id)->toStartWith('sha256:')
        ->and(mb_check_encoding((string) $trigger->events()->sole()->payload_snippet, 'UTF-8'))->toBeTrue();
});

it('drops the events a trigger is holding once it is switched off', function (): void {
    $trigger = makeTrigger($this, ['config' => ['batch_seconds' => 60]]);
    $this->postJson("/api/hooks/{$trigger->token}", ['name' => 'Ana'])->assertOk();
    $trigger->forceFill(['is_active' => false])->save();

    $this->travel(2)->minutes();
    $this->artisan('triggers:flush-batches')->assertSuccessful();

    expect($trigger->events()->sole()->status)->toBe(TriggerEventStatus::Skipped)
        ->and(Run::query()->count())->toBe(0);
});

it('answers a webhook whose workspace has been deleted without starting a run', function (): void {
    $trigger = makeTrigger($this);
    $this->workspace->delete();

    $this->postJson("/api/hooks/{$trigger->token}", ['name' => 'Ana'])->assertOk();

    expect(Run::query()->count())->toBe(0)
        ->and($trigger->events()->sole()->status)->toBe(TriggerEventStatus::Skipped);
});
