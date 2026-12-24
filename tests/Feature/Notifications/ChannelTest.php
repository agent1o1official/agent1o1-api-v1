<?php

declare(strict_types=1);

use App\Actions\Notifications\DeliverToChannel as DeliverToChannelAction;
use App\Enums\Notifications\DeliveryStatus;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Models\Workspaces\Workspace;
use App\Notifications\Notifications\ChannelDisabled;
use App\Services\Http\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app()->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => $host === 'internal.test' ? ['10.0.0.5'] : ['93.184.216.34']));
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/** Add a webhook channel and a rule sending it every notification; get the channel and its secret. */
function webhookChannel(Workspace $workspace, string $url = 'https://hooks.example.com/agent1o1'): array
{
    $response = test()->postJson("/api/v1/workspaces/{$workspace->id}/notification-channels", ['type' => 'webhook', 'name' => 'Ops', 'config' => ['url' => $url]])->assertCreated();
    $channelId = (string) $response->json('data.channel.id');

    test()->postJson("/api/v1/workspaces/{$workspace->id}/notification-routes", ['notification_channel_id' => $channelId])->assertCreated();

    return [NotificationChannel::query()->findOrFail($channelId), (string) $response->json('data.signing_secret')];
}

it('refuses channel urls that point inside our network', function (string $url): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels", ['type' => 'webhook', 'name' => 'Bad', 'config' => ['url' => $url]])
        ->assertJsonValidationErrors('config.url');
})->with(['http://127.0.0.1/hook', 'http://internal.test/hook', 'http://169.254.169.254/latest', 'ftp://example.com/file']);

it('refuses to route events that belong to a person\'s account', function (): void {
    $channelId = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels", ['type' => 'webhook', 'name' => 'Ops', 'config' => ['url' => 'https://hooks.example.com/a']])->json('data.channel.id');

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-routes", ['notification_channel_id' => $channelId, 'event_key' => 'auth.security_alert'])->assertJsonValidationErrors('event_key');
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-routes", ['notification_channel_id' => $channelId, 'category' => 'product_updates'])->assertJsonValidationErrors('category');
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-routes", ['notification_channel_id' => $channelId, 'category' => 'runs'])->assertCreated();
});

it('posts routed notifications to the webhook, signed', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response()]);
    [$channel, $secret] = webhookChannel($this->workspace);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/invitations", ['email' => 'ada@example.com', 'role' => 'viewer'])->assertCreated();

    Http::assertSent(function (Request $request) use ($secret): bool {
        $timestamp = $request->header('X-Notification-Timestamp')[0] ?? '';

        return $request['type'] === 'workspace.member_invited'
            && $request->header('X-Notification-Signature')[0] === 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), $secret);
    });

    expect($channel->deliveries()->sole()->status)->toBe(DeliveryStatus::Delivered);
});

it('only sends what the rule lets through', function (): void {
    Http::fake();
    [$channel] = webhookChannel($this->workspace);
    $channel->routes()->update(['min_severity' => 'critical']);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/invitations", ['email' => 'ada@example.com', 'role' => 'viewer']);

    Http::assertNothingSent();
});

it('switches a channel off after failing again and again, and tells the admins', function (): void {
    config()->set('notifications.channels.disable_after_failures', 2);
    Notification::fake();
    Http::fake(['hooks.example.com/*' => Http::response('nope', 404)]);
    [$channel] = webhookChannel($this->workspace);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/test")->assertJsonPath('data.ok', false);
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/test");

    expect($channel->fresh()?->is_active)->toBeFalse();
    Notification::assertSentTo($this->workspace->owner, ChannelDisabled::class);

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}", ['is_active' => true])
        ->assertJsonPath('data.channel.consecutive_failures', 0);
});

it('counts a failure toward switching the channel off only once its retries are used up', function (): void {
    config()->set('notifications.channels.disable_after_failures', 2);
    Http::fake(['hooks.example.com/*' => Http::response('down', 503)]);
    [$channel] = webhookChannel($this->workspace);
    $delivery = $channel->deliveries()->create(['workspace_id' => $this->workspace->id, 'event_key' => 'test', 'status' => DeliveryStatus::Pending, 'payload' => ['ok' => true]]);

    expect(resolve(DeliverToChannelAction::class)->handle($delivery, lastAttempt: false))->toBeTrue()
        ->and(resolve(DeliverToChannelAction::class)->handle($delivery, lastAttempt: false))->toBeTrue()
        ->and($channel->fresh()?->consecutive_failures)->toBe(0)
        ->and($channel->fresh()?->is_active)->toBeTrue();

    resolve(DeliverToChannelAction::class)->handle($delivery);

    expect($channel->fresh()?->consecutive_failures)->toBe(1);
});

it('keeps the channel url out of a connection error', function (): void {
    Http::fake(['hooks.example.com/*' => Http::failedConnection('cURL error 28: Operation timed out for https://hooks.example.com/services/tok_abc123')]);
    [$channel] = webhookChannel($this->workspace, 'https://hooks.example.com/services/tok_abc123');

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/test");

    expect($channel->fresh()?->last_error)->toContain('Could not reach the channel')->not->toContain('tok_abc123')
        ->and($channel->deliveries()->sole()->error)->not->toContain('tok_abc123');
});

it('scrubs urls from errors already stored, and can run again', function (): void {
    [$channel] = webhookChannel($this->workspace);
    $channel->forceFill(['last_error' => 'Timed out for https://hooks.example.com/services/tok_abc123'])->save();
    $delivery = $channel->deliveries()->create(['workspace_id' => $this->workspace->id, 'event_key' => 'test', 'status' => DeliveryStatus::Failed, 'payload' => [], 'error' => 'Timed out for https://hooks.example.com/services/tok_abc123']);

    $this->artisan('notifications:scrub-delivery-errors')->expectsOutputToContain('Scrubbed 2 errors')->assertSuccessful();
    $this->artisan('notifications:scrub-delivery-errors')->expectsOutputToContain('Scrubbed 0 errors')->assertSuccessful();

    expect($channel->fresh()?->last_error)->toBe('Timed out for [redacted]')
        ->and($delivery->fresh()?->error)->toBe('Timed out for [redacted]');
});

it('shows only the url host and rotates the secret', function (): void {
    [$channel, $secret] = webhookChannel($this->workspace);

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels")
        ->assertJsonPath('data.channels.0.host', 'hooks.example.com')
        ->assertJsonMissingPath('data.channels.0.config');

    $rotated = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/rotate-secret")->json('data.signing_secret');

    expect($rotated)->toStartWith('whsec_')->not->toBe($secret)
        ->and($this->workspace->auditLogs()->pluck('action')->all())->toContain(AuditAction::NotificationChannelSecretRotated);
});

it('lists only the deliveries with the status asked for', function (): void {
    [$channel] = webhookChannel($this->workspace);
    $channel->deliveries()->create(['workspace_id' => $this->workspace->id, 'event_key' => 'test', 'status' => DeliveryStatus::Delivered, 'payload' => []]);
    $channel->deliveries()->create(['workspace_id' => $this->workspace->id, 'event_key' => 'test', 'status' => DeliveryStatus::Failed, 'error' => 'The channel answered HTTP 500.', 'payload' => []]);
    $deliveries = "/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/deliveries";

    $this->getJson($deliveries)->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson("{$deliveries}?status=failed")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.error', 'The channel answered HTTP 500.');
    $this->getJson("{$deliveries}?status=lost")->assertJsonValidationErrors('status');
});

it('switches a rule from an event to a category and back to everything', function (): void {
    [$channel] = webhookChannel($this->workspace);
    $route = "/api/v1/workspaces/{$this->workspace->id}/notification-routes/{$channel->routes()->sole()->id}";

    $this->patchJson($route, ['event_key' => 'workspace.member_invited', 'category' => null, 'min_severity' => 'warning'])->assertOk()
        ->assertJsonPath('data.route.event_key', 'workspace.member_invited')->assertJsonPath('data.route.min_severity', 'warning');
    $this->patchJson($route, ['event_key' => null, 'category' => 'runs', 'min_severity' => null])->assertOk()
        ->assertJsonPath('data.route.event_key', null)->assertJsonPath('data.route.category', 'runs');
    $this->patchJson($route, ['event_key' => null, 'category' => null, 'min_severity' => null])->assertOk()
        ->assertJsonPath('data.route.category', null)->assertJsonPath('data.route.min_severity', null);
});

it("keeps another workspace's channels out of reach", function (): void {
    [$channel] = webhookChannel(Workspace::factory()->create(['owner_id' => $this->workspace->owner_id]));

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}")->assertNotFound();
    expect(NotificationDelivery::query()->count())->toBe(0);
});

it('lets only admins manage channels', function (): void {
    $editor = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $editor->id, 'role' => 'editor']);
    Passport::actingAs($editor);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels", ['type' => 'slack', 'name' => 'x', 'config' => ['url' => 'https://hooks.slack.com/x']])->assertForbidden();
});

it('clears a channel\'s failures when it is switched back on, and records what changed', function (): void {
    [$channel] = webhookChannel($this->workspace);
    $channel->forceFill(['is_active' => false, 'consecutive_failures' => 9, 'disabled_at' => now()])->save();

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}", ['name' => 'Alerts', 'is_active' => true])
        ->assertOk()
        ->assertJsonPath('data.channel.name', 'Alerts');

    $audit = $this->workspace->auditLogs()->where('action', AuditAction::NotificationChannelUpdated)->sole();
    expect($channel->refresh()->only(['is_active', 'consecutive_failures', 'disabled_at']))->toBe(['is_active' => true, 'consecutive_failures' => 0, 'disabled_at' => null])
        ->and($audit->metadata['changed'])->toEqualCanonicalizing(['name', 'is_active', 'consecutive_failures', 'disabled_at']);
});

it('deletes a rule, and a channel with the rules it has left, and records it', function (): void {
    [$channel] = webhookChannel($this->workspace);
    $first = $channel->routes()->sole();
    $second = $channel->routes()->create(['workspace_id' => $this->workspace->id, 'category' => 'runs']);

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/notification-routes/{$first->id}")->assertOk();
    $this->assertModelMissing($first);
    $this->assertModelExists($channel);
    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}")->assertOk();

    $this->assertModelMissing($channel);
    $this->assertModelMissing($second);
    expect($this->workspace->auditLogs()->pluck('action')->all())->toContain(AuditAction::NotificationChannelDeleted);
});
