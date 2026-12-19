<?php

declare(strict_types=1);

use App\Enums\Triggers\ProviderEventStatus;
use App\Enums\Triggers\SubscriptionStatus;
use App\Models\Runs\Run;
use App\Models\Triggers\ProviderEvent;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use App\Models\Workspaces\Workspace;
use App\Services\Http\SafeHttp;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeItemPush;
use Tests\Fakes\FakeTriggerTarget;
use Tests\Fakes\FakeWatchedPush;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    $this->target = new FakeTriggerTarget;
    resolve(TriggerTargets::class)->register($this->target);
    $this->items = new FakeItemPush;
    $this->watched = new FakeWatchedPush;
    resolve(PushSources::class)->register($this->items, $this->items);
    resolve(PushSources::class)->register($this->watched, $this->watched);
    $this->workspace = Workspace::factory()->create();
    $this->targetId = (string) Str::uuid();
    $this->target->workspaces[$this->targetId] = $this->workspace->id;
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/triggers";
    Passport::actingAs($this->workspace->owner);
});

/** Make a polling trigger through the API and get it. */
function pushed(object $test, array $config): Trigger
{
    $id = $test->postJson($test->base, ['target_type' => 'fake_target', 'target_id' => $test->targetId, 'type' => 'polling', 'config' => $config])->assertCreated()->json('data.trigger.id');

    return Trigger::query()->findOrFail($id);
}

it('subscribes a trigger and delivers the items a provider pushes, once each', function (): void {
    $trigger = pushed($this, ['node_type' => 'rss_read', 'node_config' => ['url' => 'https://feeds.example.com/rss', 'team' => 'T1']]);

    expect($trigger->subscription)->toMatchArray(['provider' => 'acme', 'routing_key' => 'T1'])
        ->and($trigger->subscription?->status)->toBe(SubscriptionStatus::Active);

    $send = fn (array $body, string $secret = 'shh') => $this->postJson('/api/hooks/apps/acme', $body, ['X-Acme-Secret' => $secret]);

    $send(['type' => 'ping'])->assertOk()->assertJson(['pong' => true]);
    $send(['id' => 'e1', 'team' => 'T1', 'message' => ['id' => 'm1', 'text' => 'hi']], 'nope')->assertUnauthorized();
    $send(['id' => 'e1', 'team' => 'T1', 'message' => ['id' => 'm1', 'text' => 'hi']])->assertOk();
    $send(['id' => 'e1', 'team' => 'T1', 'message' => ['id' => 'm1', 'text' => 'hi']])->assertOk();
    $send(['id' => 'e2', 'team' => 'T1', 'message' => ['id' => 'm2', 'channel' => 'muted']])->assertOk();
    $send(['id' => 'e3', 'team' => 'T9', 'message' => ['id' => 'm3']])->assertOk();

    expect(Run::query()->sole()->input)->toBe(['id' => 'm1', 'text' => 'hi'])
        ->and(ProviderEvent::query()->where('event_id', 'e1')->sole()->status)->toBe(ProviderEventStatus::Routed)
        ->and(ProviderEvent::query()->where('event_id', 'e2')->sole()->status)->toBe(ProviderEventStatus::Dropped)
        ->and($trigger->refresh()->pollIntervalMinutes())->toBe(15);

    $this->getJson($this->base)->assertJsonPath('data.0.status.state', 'listening')->assertJsonPath('data.0.status.delivery.mode', 'instant');

    $this->items->enabled = false;
    $this->postJson('/api/hooks/apps/acme', [], ['X-Acme-Secret' => 'shh'])->assertNotFound();
    $this->patchJson("{$this->base}/{$trigger->id}", ['is_active' => false])->assertOk();

    expect(TriggerSubscription::query()->count())->toBe(0);
});

it('shares one watch, polls when it says something changed, and falls back when push misses', function (): void {
    Http::fakeSequence('api.example.com/*')
        ->push(['data' => [['id' => 1]]])
        ->push(['data' => [['id' => 2], ['id' => 1]]])
        ->push(['data' => [['id' => 3], ['id' => 2], ['id' => 1]]]);
    $config = ['url' => 'https://api.example.com/items', 'items_path' => 'data', 'newest_first' => true];
    $first = pushed($this, $config);
    $second = pushed($this, [...$config, 'url' => 'https://api.example.com/items?b']);

    expect($this->watched->created)->toBe(1)
        ->and(ProviderWatch::query()->sole()->subscriptions()->count())->toBe(2)
        ->and($first->subscription?->routing_key)->toBe('w-1');

    $second->delete();
    $this->artisan('triggers:run-due');
    $this->postJson('/api/hooks/apps/mailbox', ['id' => 'c1', 'watch' => 'w-1'])->assertOk();

    expect(Run::query()->sole()->input)->toBe(['id' => 2])
        ->and($first->subscription()->sole()->status)->toBe(SubscriptionStatus::Active);

    $this->travel(20)->minutes();
    $this->artisan('triggers:run-due');

    expect(Run::query()->count())->toBe(2)
        ->and($first->subscription()->sole()->status)->toBe(SubscriptionStatus::Degraded);
});

it('renews watches, drops to polling once one expires, and removes unused ones after a grace period', function (): void {
    $trigger = pushed($this, ['url' => 'https://api.example.com/items']);
    $watch = ProviderWatch::query()->sole();

    $this->travel(21)->hours();
    $this->artisan('triggers:renew-watches')->assertSuccessful();

    expect($watch->refresh()->external_id)->toBe('w-renewed')
        ->and($trigger->subscription()->sole()->routing_key)->toBe('w-renewed');

    $this->watched->failRenewal = true;
    $this->travel(2)->days();
    $this->artisan('triggers:renew-watches')->assertSuccessful();

    expect($watch->refresh()->status)->toBe(SubscriptionStatus::Degraded)
        ->and($trigger->subscription()->sole()->status)->toBe(SubscriptionStatus::Degraded);

    $this->postJson('/api/hooks/apps/mailbox', ['id' => 'l1', 'type' => 'lifecycle', 'watch' => 'w-renewed'])->assertOk();
    expect(ProviderEvent::query()->sole()->status)->toBe(ProviderEventStatus::Routed);

    $trigger->delete();
    $this->travel(6)->minutes();
    $this->artisan('triggers:collect-watches')->assertSuccessful();
    expect(ProviderWatch::query()->count())->toBe(1);

    $this->travel(11)->minutes();
    $this->artisan('triggers:collect-watches')->assertSuccessful();

    expect(ProviderWatch::query()->count())->toBe(0)
        ->and($this->watched->deleted)->toBe(1);
});
