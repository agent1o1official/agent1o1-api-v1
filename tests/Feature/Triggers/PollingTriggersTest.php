<?php

declare(strict_types=1);

use App\Enums\Triggers\TriggerEventStatus;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeTriggerTarget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    $this->target = new FakeTriggerTarget;
    resolve(TriggerTargets::class)->register($this->target);
    $this->workspace = Workspace::factory()->create();
    $this->targetId = (string) Str::uuid();
    $this->target->workspaces[$this->targetId] = $this->workspace->id;
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/triggers";
    Passport::actingAs($this->workspace->owner);
});

/** Make a polling trigger through the API and get it. */
function poller(object $test, array $config): Trigger
{
    $id = $test->postJson($test->base, ['target_type' => 'fake_target', 'target_id' => $test->targetId, 'type' => 'polling', 'config' => $config])->assertCreated()->json('data.trigger.id');

    return Trigger::query()->findOrFail($id);
}

it('takes a baseline first, then runs each new item once, paging by cursor', function (): void {
    Http::fakeSequence('api.example.com/*')
        ->push(['data' => [['id' => 2], ['id' => 1]]])
        ->push(['data' => [['id' => 3], ['id' => 2]]])
        ->push(['data' => []]);
    $trigger = poller($this, ['url' => 'https://api.example.com/items', 'items_path' => 'data', 'newest_first' => true, 'cursor_param' => 'after', 'poll_interval_minutes' => 5]);

    $this->artisan('triggers:run-due')->assertSuccessful();

    expect($trigger->events()->where('status', TriggerEventStatus::Ignored)->count())->toBe(2)
        ->and(Run::query()->count())->toBe(0)
        ->and($trigger->refresh()->poll_cursor)->toBe(['value' => 2, 'idle' => 0])
        ->and($trigger->next_poll_at?->isFuture())->toBeTrue();

    $this->artisan('triggers:run-due')->assertSuccessful();
    expect(Http::recorded())->toHaveCount(1);

    $this->travel(10)->minutes();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect(Run::query()->sole()->input)->toBe(['id' => 3])
        ->and($trigger->refresh()->poll_cursor['value'])->toBe(3);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'after=2'));

    $this->travel(10)->minutes();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect($trigger->refresh()->poll_cursor)->toBe(['value' => 3, 'idle' => 1]);
    $this->getJson($this->base)->assertOk()->assertJsonPath('data.0.status.state', 'checking')->assertJsonPath('data.0.status.delivery.label', 'Checks every 5 min');
});

it('reads an app reader node and starts from the beginning when asked', function (): void {
    Http::fake(['feeds.example.com/*' => Http::response('<rss><channel><item><guid>a</guid><title>First</title></item></channel></rss>', 200, ['Content-Type' => 'application/rss+xml'])]);
    $trigger = poller($this, ['node_type' => 'rss_read', 'node_config' => ['url' => 'https://feeds.example.com/rss'], 'start_from' => 'beginning']);

    expect($trigger->pollIntervalMinutes())->toBe(15);

    $this->artisan('triggers:run-due')->assertSuccessful();

    expect($trigger->events()->sole()->status)->toBe(TriggerEventStatus::Fired)
        ->and(Run::query()->sole()->input['title'])->toBe('First');

    $this->getJson("{$this->base}/{$trigger->id}/sample")->assertOk()->assertJsonPath('data.items.0.id', 'a');
});

it('refuses an app action that can\'t act as a trigger, when made and when changed', function (string $type): void {
    $this->postJson($this->base, ['target_type' => 'fake_target', 'target_id' => $this->targetId, 'type' => 'polling', 'config' => ['node_type' => $type]])->assertUnprocessable()->assertJsonValidationErrors('config.node_type');

    $config = ['node_type' => 'rss_read', 'node_config' => ['url' => 'https://feeds.example.com/rss']];
    $trigger = poller($this, $config);

    $this->patchJson("{$this->base}/{$trigger->id}", ['config' => [...$config, 'node_type' => $type]])->assertUnprocessable()->assertJsonValidationErrors('config.node_type');

    expect($trigger->refresh()->config['node_type'])->toBe('rss_read');
})->with([
    'an action' => 'gmail_send_email',
    'no such step' => 'nope',
]);

it('counts a broken source at once but only a long run of temporary errors', function (): void {
    config()->set('triggers.poll_transient_failures_before_count', 2);
    Http::fakeSequence('api.example.com/*')
        ->push([], 503)
        ->push([], 503)
        ->push([], 404);
    $trigger = poller($this, ['url' => 'https://api.example.com/items']);

    $this->artisan('triggers:run-due');
    expect($trigger->refresh()->consecutive_failure_count)->toBe(0);

    $this->travel(20)->minutes();
    $this->artisan('triggers:run-due');
    expect($trigger->refresh()->consecutive_failure_count)->toBe(1);

    $this->travel(20)->minutes();
    $this->artisan('triggers:run-due');
    expect($trigger->refresh()->consecutive_failure_count)->toBe(2);

    $this->getJson("{$this->base}/{$trigger->id}/sample")->assertUnprocessable();
});

it('finds a new item past the per-poll cap', function (): void {
    config()->set('triggers.poll_max_items', 2);
    Http::fakeSequence('api.example.com/*')
        ->push([['id' => 1], ['id' => 2], ['id' => 3]])
        ->push([['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]]);
    $trigger = poller($this, ['url' => 'https://api.example.com/items', 'poll_interval_minutes' => 5]);

    $this->artisan('triggers:run-due')->assertSuccessful();
    $this->travel(10)->minutes();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect(Run::query()->sole()->input)->toBe(['id' => 4]);
});

it('takes a new baseline when the source changes', function (): void {
    Http::fake([
        'api.example.com/old' => Http::response([['id' => 1]]),
        'api.example.com/new' => Http::response([['id' => 7], ['id' => 8]]),
    ]);
    $trigger = poller($this, ['url' => 'https://api.example.com/old', 'poll_interval_minutes' => 5]);
    $this->artisan('triggers:run-due')->assertSuccessful();

    $this->patchJson("{$this->base}/{$trigger->id}", ['config' => ['url' => 'https://api.example.com/new', 'poll_interval_minutes' => 5]])->assertOk();
    $this->travel(10)->minutes();
    $this->artisan('triggers:run-due')->assertSuccessful();

    expect(Run::query()->count())->toBe(0);
});
