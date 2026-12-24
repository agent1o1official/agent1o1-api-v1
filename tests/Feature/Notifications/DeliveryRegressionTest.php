<?php

declare(strict_types=1);

use App\Actions\Notifications\DeliverToChannel;
use App\Actions\Notifications\SendDailySummaries;
use App\Enums\Notifications\ChannelType;
use App\Enums\Notifications\DeliveryStatus;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\InboxNotification;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Models\Notifications\NotificationDigestItem;
use App\Models\Notifications\NotificationRoute;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;
use App\Notifications\Notifications\ChannelDisabled;
use App\Notifications\Notifications\DailySummary;
use App\Services\Http\SafeHttp;
use App\Services\Notifications\DeliveryGate;
use App\Services\Notifications\PreferenceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Fakes\FakeInboxNotice;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app()->instance(SafeHttp::class, new SafeHttp(fn (string $host): array => ['93.184.216.34']));
    Http::preventStrayRequests();
    $this->workspace = Workspace::factory()->create();
});

/** Add a webhook channel to the workspace. */
function regressionChannel(Workspace $workspace, bool $active = true): NotificationChannel
{
    return NotificationChannel::query()->create(['workspace_id' => $workspace->id, 'type' => ChannelType::Webhook, 'name' => 'Ops', 'config' => ['url' => 'https://hooks.example.com/a'], 'is_active' => $active]);
}

/** Queue a delivery to the channel, with the channel loaded as a worker would have it. */
function regressionDelivery(NotificationChannel $channel): NotificationDelivery
{
    return NotificationDelivery::query()->create(['workspace_id' => $channel->workspace_id, 'notification_channel_id' => $channel->id, 'event_key' => 'test', 'status' => DeliveryStatus::Pending, 'payload' => ['ok' => true]])->load('channel');
}

it('counts every failure of workers that loaded the channel at the same time, and tells the admins once', function (): void {
    config()->set('notifications.channels.disable_after_failures', 2);
    Notification::fake();
    Http::fake(['hooks.example.com/*' => Http::response('nope', 404)]);
    $channel = regressionChannel($this->workspace);
    [$first, $second, $third] = [regressionDelivery($channel), regressionDelivery($channel), regressionDelivery($channel)];

    foreach ([$first, $second, $third] as $delivery) {
        resolve(DeliverToChannel::class)->handle($delivery);
    }

    expect($channel->fresh()?->is_active)->toBeFalse()
        ->and($channel->fresh()?->consecutive_failures)->toBe(3);
    Notification::assertSentToTimes($this->workspace->owner, ChannelDisabled::class, 1);
});

it('clears failures counted after the channel was loaded once a delivery succeeds', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response()]);
    $channel = regressionChannel($this->workspace);
    $delivery = regressionDelivery($channel);
    NotificationChannel::query()->whereKey($channel->id)->update(['consecutive_failures' => 3]);

    resolve(DeliverToChannel::class)->handle($delivery);

    expect($channel->fresh()?->consecutive_failures)->toBe(0);
});

it('posts a test to a channel that is switched off', function (): void {
    Http::fake(['hooks.example.com/*' => Http::response()]);
    Passport::actingAs($this->workspace->owner);
    $channel = regressionChannel($this->workspace, active: false);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/notification-channels/{$channel->id}/test")->assertJsonPath('data.ok', true);

    expect($channel->fresh()?->is_active)->toBeFalse();
    Http::assertSentCount(1);
});

it('replaces the event with the category when a rule is changed to a category', function (): void {
    Passport::actingAs($this->workspace->owner);
    $channel = regressionChannel($this->workspace);
    $route = NotificationRoute::query()->create(['workspace_id' => $this->workspace->id, 'notification_channel_id' => $channel->id, 'event_key' => NotificationType::RunFailed]);

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/notification-routes/{$route->id}", ['category' => 'billing'])
        ->assertOk()
        ->assertJsonPath('data.route.category', 'billing')
        ->assertJsonPath('data.route.event_key', null);
});

it('refuses a workspace filter that is not an id', function (): void {
    Passport::actingAs($this->workspace->owner);

    $this->getJson('/api/v1/notifications?workspace_id=abc')->assertJsonValidationErrors('workspace_id');
    $this->getJson('/api/v1/notifications?workspace_id=none')->assertOk();
});

it('queues an email for the daily summary on the retry after storing it failed', function (): void {
    $user = User::factory()->create();
    AccountNotificationPreference::query()->create(['user_id' => $user->id, 'key' => NotificationType::AgentActionApprovalRequested->value, 'in_app' => false, 'email' => true, 'email_digest' => true]);
    $notification = new class(NotificationType::AgentActionApprovalRequested, 'Approval needed') extends AppNotification
    {
        /** Get a key that makes it send once. */
        public function idempotencyKey(): string
        {
            return 'approval:digest-1';
        }
    };
    $notification->id = (string) Str::uuid();
    $broken = true;
    NotificationDigestItem::creating(function () use (&$broken): void {
        if ($broken) {
            $broken = false;

            throw new RuntimeException('The database went away.');
        }
    });

    // Sent at once, since an anonymous notification can't be queued.
    expect(fn () => $user->notifyNow($notification))->toThrow(RuntimeException::class);
    $user->notifyNow($notification);

    expect(NotificationDigestItem::query()->count())->toBe(1);
});

it('drops held marketing from the summary of someone who has since opted out', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    NotificationDigestItem::query()->create(['user_id' => $user->id, 'event_key' => NotificationType::ProductNews->value, 'title' => 'Offer']);
    $user->forceFill(['marketing_opted_out_at' => now()])->save();

    expect(resolve(SendDailySummaries::class)->handle())->toBe(0)
        ->and(NotificationDigestItem::query()->count())->toBe(0);
    Notification::assertNotSentTo($user, DailySummary::class);
});

it('shows visitors an entry whose audience was cleared', function (): void {
    ChangelogEntry::query()->create(['slug' => 'for-all', 'title' => 'For all', 'summary' => 'Everyone.', 'body' => 'Everyone.', 'category' => 'feature', 'visibility' => 'public', 'status' => 'published', 'published_at' => now()->subMinute(), 'audience' => []]);

    $this->getJson('/api/v1/changelog')->assertOk()->assertJsonPath('data.total', 1);
});

it('keeps default emails when a category setting changes only the inbox', function (): void {
    $user = $this->workspace->owner;
    Passport::actingAs($user);
    $url = "/api/v1/workspaces/{$this->workspace->id}/notification-preferences";

    $this->putJson($url, ['preferences' => [['key' => NotificationCategory::Billing->preferenceKey(), 'in_app' => false]]])
        ->assertOk()
        ->assertJsonPath('data.preferences.0.email', null);

    $preference = resolve(PreferenceResolver::class)->resolve($user, NotificationType::PaymentFailed, $this->workspace->id);

    expect($preference->inApp)->toBeFalse()->and($preference->email)->toBeTrue();
});

it('lets the notification holding a claim pass again after its worker died', function (): void {
    $gate = resolve(DeliveryGate::class);
    $make = fn (): AppNotification => new class(NotificationType::CreditsLow, 'Low', workspaceId: 'w1') extends AppNotification {};
    $first = $make();
    $first->id = (string) Str::uuid();
    $repeat = $make();
    $repeat->id = (string) Str::uuid();

    expect($gate->allows($first, 'mail:u1'))->toBeTrue()
        ->and($gate->allows($first, 'mail:u1'))->toBeTrue()
        ->and($gate->allows($repeat, 'mail:u1'))->toBeFalse();
});

it('queues notifications with more than one try', function (): void {
    Queue::fake();

    $this->workspace->owner->notify(new FakeInboxNotice($this->workspace->id));

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->tries === 3);
});

it('does not fail when a stored inbox notification is sent again', function (): void {
    $notification = new FakeInboxNotice($this->workspace->id);
    $notification->id = (string) Str::uuid();

    $this->workspace->owner->notify($notification);
    $this->workspace->owner->notify($notification);

    expect(InboxNotification::query()->count())->toBe(1);
});

it('archives and unarchives everything', function (): void {
    $this->workspace->owner->notify(new FakeInboxNotice($this->workspace->id));
    Passport::actingAs($this->workspace->owner);

    $this->postJson('/api/v1/notifications/archive', ['all' => true])->assertJsonPath('data.updated', 1);
    $this->postJson('/api/v1/notifications/unarchive', ['all' => true])->assertJsonPath('data.updated', 1);
});

it('marks a queued delivery failed once its channel is switched off', function (): void {
    $delivery = regressionDelivery(regressionChannel($this->workspace, active: false));

    resolve(DeliverToChannel::class)->handle($delivery);

    expect($delivery->fresh()?->status)->toBe(DeliveryStatus::Failed);
    Http::assertNothingSent();
});

it('keeps the summary items when the summary cannot be queued', function (): void {
    Exceptions::fake();
    Mail::extend('unreachable', fn (): AbstractTransport => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Unreachable.');
        }

        public function __toString(): string
        {
            return 'unreachable://';
        }
    });
    config()->set('mail.mailers.unreachable', ['transport' => 'unreachable']);
    config()->set('mail.default', 'unreachable');
    resolve(MailManager::class)->purge('unreachable');
    // The sync queue sends while pushing, so a failing transport stands in for a failed push.
    NotificationDigestItem::query()->create(['user_id' => $this->workspace->owner_id, 'event_key' => NotificationType::RunFailed->value, 'title' => 'A run failed']);

    expect(resolve(SendDailySummaries::class)->handle())->toBe(0)
        ->and(NotificationDigestItem::query()->count())->toBe(1);
    Exceptions::assertReported(TransportException::class);
});
