<?php

declare(strict_types=1);

use App\Actions\Notifications\SendNotification;
use App\Enums\Auth\AuthEvent;
use App\Enums\Notifications\NotificationType;
use App\Enums\Workspaces\Role;
use App\Events\Notifications\InboxChanged;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelMessage;
use App\Models\Notifications\InboxNotification;
use App\Models\Notifications\NotificationDelivery;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;
use App\Notifications\Auth\SecurityAlert;
use App\Notifications\Billing\CreditsRunningLow;
use App\Services\Notifications\NotificationLinks;
use App\Services\Notifications\PreferenceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Event::fake([InboxChanged::class]);
    $this->admin = User::factory()->create();
    $this->workspace = Workspace::factory()->withMember($this->admin, Role::Admin)->create();
});

/** Invite someone as the workspace owner. */
function inviteSomeone(Workspace $workspace, string $email = 'new@example.com'): void
{
    Passport::actingAs($workspace->owner);
    test()->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => $email, 'role' => 'viewer'])->assertCreated();
    resolve('auth')->forgetGuards();
}

it('puts member news in the inbox of the other owners and admins, live', function (): void {
    inviteSomeone($this->workspace);
    Passport::actingAs($this->admin);

    $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.type', 'workspace.member_invited')
        ->assertJsonPath('data.0.action.url', "/{$this->workspace->id}/settings/members");

    expect($this->workspace->owner->notifications()->count())->toBe(0);
    Event::assertDispatched(InboxChanged::class, fn (InboxChanged $event): bool => $event->userId === $this->admin->id);
});

it('counts, reads, archives and deletes notifications', function (): void {
    inviteSomeone($this->workspace, 'a@example.com');
    inviteSomeone($this->workspace, 'b@example.com');
    Passport::actingAs($this->admin);
    [$first, $second] = $this->admin->notifications()->pluck('id')->all();

    $this->getJson('/api/v1/notifications/summary')->assertJsonPath('data.unread', 2)->assertJsonPath('data.by_category.workspace', 2);

    $this->postJson("/api/v1/notifications/{$first}/read")->assertOk()->assertJsonPath('data.notification.read_at', fn (?string $readAt): bool => $readAt !== null);
    $this->postJson('/api/v1/notifications/archive', ['ids' => [$second]])->assertJsonPath('data.updated', 1);

    $this->getJson('/api/v1/notifications?status=archived')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/notifications/summary')->assertJsonPath('data.unread', 0);

    $this->deleteJson("/api/v1/notifications/{$first}")->assertOk();
    expect($this->admin->notifications()->count())->toBe(1);
});

it('marks everything read', function (): void {
    inviteSomeone($this->workspace, 'a@example.com');
    inviteSomeone($this->workspace, 'b@example.com');
    Passport::actingAs($this->admin);

    $this->postJson('/api/v1/notifications/mark-all-read')->assertJsonPath('data.updated', 2);
});

it('deletes the chosen notifications, and with all only the archived ones', function (): void {
    foreach (['a', 'b', 'c', 'd'] as $name) {
        inviteSomeone($this->workspace, "{$name}@example.com");
    }

    Passport::actingAs($this->admin);
    [$chosen, $archived, $kept] = $this->admin->notifications()->pluck('id')->all();

    $this->postJson('/api/v1/notifications/delete', ['ids' => [$chosen]])->assertOk()->assertJsonPath('data.deleted', 1);
    $this->postJson('/api/v1/notifications/archive', ['ids' => [$archived]])->assertOk();
    $this->postJson('/api/v1/notifications/delete', ['all' => true])->assertOk()->assertJsonPath('data.deleted', 1);

    expect($this->admin->notifications()->count())->toBe(2)
        ->and($this->admin->notifications()->whereKey($kept)->exists())->toBeTrue();
});

it("does not delete another person's notifications", function (): void {
    inviteSomeone($this->workspace);
    $id = $this->admin->notifications()->value('id');
    Passport::actingAs(User::factory()->create());

    $this->postJson('/api/v1/notifications/delete', ['ids' => [$id]])->assertOk()->assertJsonPath('data.deleted', 0);
    $this->postJson('/api/v1/notifications/delete', [])->assertJsonValidationErrors('ids');

    expect($this->admin->notifications()->count())->toBe(1);
});

it("acts on only the account's own notifications when the workspace is none", function (): void {
    inviteSomeone($this->workspace);
    $this->admin->notify(new SecurityAlert(AuthEvent::PasswordChanged));
    Passport::actingAs($this->admin);

    $this->postJson('/api/v1/notifications/archive', ['all' => true, 'workspace_id' => 'none'])->assertOk()->assertJsonPath('data.updated', 1);

    expect($this->admin->notifications()->whereNotNull('archived_at')->pluck('event_key')->all())->toBe(['auth.security_alert']);
});

it("keeps other people's notifications out of reach", function (): void {
    inviteSomeone($this->workspace);
    Passport::actingAs(User::factory()->create());

    $this->deleteJson('/api/v1/notifications/'.$this->admin->notifications()->value('id'))->assertNotFound();
});

it('follows the event and category settings, but never for mandatory events', function (): void {
    Passport::actingAs($this->admin);
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/notification-preferences", ['preferences' => [['key' => 'category:workspace', 'in_app' => false]]])
        ->assertOk()
        ->assertJsonPath('data.preferences.0.key', 'category:workspace');
    resolve('auth')->forgetGuards();

    inviteSomeone($this->workspace);
    $this->admin->notify(new SecurityAlert(AuthEvent::PasswordChanged));

    expect($this->admin->notifications()->pluck('event_key')->all())->toBe(['auth.security_alert']);
});

it('refuses settings for mandatory events', function (): void {
    Passport::actingAs($this->admin);

    $this->putJson('/api/v1/notifications/preferences', ['preferences' => [['key' => 'auth.security_alert', 'email' => false]]])
        ->assertJsonValidationErrors('preferences.0.key');
});

it('folds repeats of a grouped event into one notification', function (): void {
    $send = resolve(SendNotification::class);
    $send->handle([$this->admin], new CreditsRunningLow($this->workspace->id, $this->workspace->name, 75));
    $send->handle([$this->admin], new CreditsRunningLow($this->workspace->id, $this->workspace->name, 90));

    expect($this->admin->notifications()->sole()->group_count)->toBe(2);
});

it('switches an email off from the one-click unsubscribe link', function (): void {
    $link = NotificationLinks::oneClickUnsubscribe($this->admin, NotificationType::MemberInvited, $this->workspace->id);

    $this->post($link)->assertOk();
    $this->post($link.'x')->assertForbidden();

    $this->assertDatabaseHas('notification_preferences', ['user_id' => $this->admin->id, 'key' => 'workspace.member_invited', 'email' => false]);
});

it('links to the page it is about', function (NotificationType $type, array $data, string $path): void {
    expect($type->actionPath('ws', $data))->toBe("/ws/{$path}");
})->with([
    'account to reconnect' => [NotificationType::AccountNeedsReconnect, ['connector_credential_id' => 'c1'], 'apps?account=c1'],
    'account not known' => [NotificationType::AccountNeedsReconnect, [], 'apps'],
    'daily brief' => [NotificationType::OrbBriefReady, [], 'assistant'],
    'review' => [NotificationType::PublishReviewRequested, ['workflow_id' => 'w1', 'publish_request_id' => 'p1'], 'workflows/w1?publish_request=p1'],
    'review not known' => [NotificationType::PublishRequestDecided, ['workflow_id' => 'w1'], 'workflows/w1'],
]);

it('lists the catalogue by category', function (): void {
    Passport::actingAs($this->admin);

    $this->getJson('/api/v1/notifications/catalog')
        ->assertOk()
        ->assertJsonPath('data.categories.0.key', 'workspace')
        ->assertJsonPath('data.categories.0.events.0.key', 'workspace.member_invited');
});

it('deletes old notifications, delivery records and channel messages, keeping unread ones longer', function (): void {
    foreach (['a', 'b', 'c'] as $name) {
        inviteSomeone($this->workspace, "{$name}@example.com");
    }

    [$read, $unread, $ancient] = $this->admin->notifications()->get()->all();
    $read->forceFill(['read_at' => now(), 'occurred_at' => now()->subDays(100)])->save();
    $unread->forceFill(['occurred_at' => now()->subDays(100)])->save();
    $ancient->forceFill(['occurred_at' => now()->subDays(200)])->save();
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => 'Bot', 'external_id' => '1', 'webhook_secret' => 'x']);

    foreach ([1, 100] as $days) {
        ChannelMessage::query()->create(['account_id' => $account->id, 'direction' => 'out', 'status' => 'sent', 'idempotency_key' => "m{$days}", 'text' => 'x'])->forceFill(['created_at' => now()->subDays($days)])->save();
    }

    $this->artisan('model:prune', ['--model' => [InboxNotification::class, NotificationDelivery::class, ChannelMessage::class]])->assertSuccessful();

    expect($this->admin->notifications()->pluck('id')->all())->toBe([$unread->id])
        ->and(ChannelMessage::query()->pluck('idempotency_key')->all())->toBe(['m1']);
});

it('lets someone unsubscribe from an email link without signing in, only once they confirm on the page', function (): void {
    $mail = (string) new class(NotificationType::MemberInvited, 'Sam joined', workspaceId: $this->workspace->id) extends AppNotification {}->toMail($this->admin)->render();
    preg_match('/href="([^"]+notifications\/unsubscribe[^"]+)"/', $mail, $found);
    $link = html_entity_decode($found[1] ?? '');

    expect($link)->toBe(NotificationLinks::oneClickUnsubscribe($this->admin, NotificationType::MemberInvited, $this->workspace->id));

    $this->get($link)->assertOk()->assertSee('Stop "Someone was invited" emails?', false)->assertSee('<form method="POST"', false);
    $this->assertDatabaseMissing('notification_preferences', ['user_id' => $this->admin->id, 'key' => 'workspace.member_invited']);

    $this->post($link)->assertOk()->assertSee('You are unsubscribed');
    $this->assertDatabaseHas('notification_preferences', ['user_id' => $this->admin->id, 'key' => 'workspace.member_invited', 'email' => false]);
    $this->get($link.'x')->assertForbidden();
});

it('keeps an inherited field when a first change sets only the other one', function (): void {
    Passport::actingAs($this->admin);
    $resolver = resolve(PreferenceResolver::class);
    $event = NotificationType::AgentActionApprovalRequested;
    $key = $event->value;

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/notification-preferences", ['preferences' => [['key' => $key, 'in_app' => false]]])->assertOk();

    $preference = $resolver->resolve($this->admin, $event, $this->workspace->id);
    expect($preference->inApp)->toBeFalse()
        ->and($preference->email)->toBe($event->definition()->defaultEmail);

    $category = $event->definition()->category->preferenceKey();
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/notification-preferences", ['preferences' => [['key' => $category, 'email' => false]]])->assertOk();
    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/notification-preferences", ['preferences' => [['key' => NotificationType::AgentChatNeedsAttention->value, 'in_app' => false]]])->assertOk();

    expect($resolver->resolve($this->admin, NotificationType::AgentChatNeedsAttention, $this->workspace->id)->email)->toBeFalse();
});
