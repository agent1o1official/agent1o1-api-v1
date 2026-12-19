<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Notifications\NotificationType;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelInterest;
use App\Models\Channels\ChannelMessage;
use App\Models\Channels\ChannelSetting;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Workspaces\Workspace;
use App\Notifications\Channels\ChannelOpened;
use App\Notifications\Channels\ChannelPaused;
use App\Notifications\Channels\ChannelResumed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Operator);
    $this->headers = superAdminHeaders($this->admin);
    $this->workspace = Workspace::factory()->create();
    $this->member = $this->workspace->owner;
});

it('keeps a coming-soon channel from being connected and tells waiting people when it opens', function (): void {
    Notification::fake();
    $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram', ['status' => 'coming_soon', 'message' => 'Launching next week', 'reason' => 'Not ready for launch yet'], $this->headers)->assertOk();

    Passport::actingAs($this->member);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/channels/availability")->assertOk()->assertJsonFragment(['kind' => 'telegram', 'status' => 'coming_soon', 'can_connect' => false]);
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/accounts", ['kind' => 'telegram', 'name' => 'Bot', 'credentials' => ['token' => 'x']])->assertUnprocessable();
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/channels/availability/telegram/interest")->assertCreated();

    $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram', ['status' => 'enabled', 'reason' => 'Launch day is here'], $this->headers)->assertOk();

    Notification::assertSentTo($this->member, ChannelOpened::class, fn (ChannelOpened $notification): bool => $notification->type === NotificationType::ChannelAvailable);
    expect(ChannelInterest::query()->whereNull('notified_at')->count())->toBe(0);
});

it('lets beta workspaces in while others wait', function (): void {
    $this->patchJson('/api/super-admin/v1/system/channel-settings/slack', ['status' => 'beta', 'reason' => 'Trying it with a few teams'], $this->headers)->assertOk();
    $this->postJson('/api/super-admin/v1/system/channel-settings/slack/beta-workspaces', ['workspace_id' => $this->workspace->id], $this->headers)->assertCreated();

    Passport::actingAs($this->member);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/channels/availability")->assertOk()->assertJsonFragment(['kind' => 'slack', 'status' => 'beta', 'can_connect' => true]);

    $this->getJson('/api/super-admin/v1/system/channel-settings/slack', $this->headers)->assertOk()->assertJsonPath('data.beta_workspaces', 1)->assertJsonCount(1, 'data.history');
});

it('answers the system health views', function (): void {
    foreach (['services', 'horizon', 'notifications', 'channels', 'channel-settings', 'failed-jobs/summary'] as $path) {
        $this->getJson("/api/super-admin/v1/system/{$path}", $this->headers)->assertOk();
    }

    $this->postJson('/api/super-admin/v1/system/failed-jobs/flush', stepUp($this->admin), $this->headers)->assertOk()->assertJsonPath('data.deleted', 0);
});

it('opens a channel at its set time, and pauses and brings back one whose messages fail', function (): void {
    Notification::fake();
    $this->patchJson('/api/super-admin/v1/system/channel-settings/discord', ['status' => 'coming_soon', 'reason' => 'Not ready for launch yet'], $this->headers)->assertOk();
    $entry = ChangelogEntry::query()->create(['slug' => 'discord', 'title' => 'Discord is here', 'summary' => 'S', 'body' => 'B']);
    $this->patchJson('/api/super-admin/v1/system/channel-settings/discord/plan', ['scheduled_status' => 'enabled', 'scheduled_for' => now()->addHour()->toIso8601String(), 'launch_changelog_entry_id' => $entry->id], $this->headers)->assertOk();
    $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram/plan', ['auto_pause' => true], $this->headers)->assertOk()->assertJsonPath('data.auto_pause', true);
    $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram/plan', ['default_monthly_credits' => 500], $this->headers)->assertOk()->assertJsonPath('data.default_monthly_credits', 500);
    $account = ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => 'Bot', 'external_id' => '1', 'webhook_secret' => 'x']);
    $status = fn (string $kind): string => ChannelSetting::query()->where('kind', $kind)->sole()->status->value;

    $this->artisan('super-admin:watch-channels')->assertSuccessful();
    expect($status('discord'))->toBe('coming_soon')->and($status('telegram'))->toBe('enabled');

    foreach (range(1, 20) as $number) {
        ChannelMessage::query()->create(['account_id' => $account->id, 'direction' => 'out', 'status' => $number > 5 ? 'failed' : 'sent', 'idempotency_key' => "m{$number}", 'text' => 'x']);
    }
    $this->artisan('super-admin:watch-channels')->assertSuccessful();
    expect($status('telegram'))->toBe('maintenance');

    $this->travel(61)->minutes();
    $this->artisan('super-admin:watch-channels')->assertSuccessful();
    expect($status('discord'))->toBe('enabled')->and($status('telegram'))->toBe('enabled');
    expect($entry->refresh()->getAttribute('status'))->toBe('published')->and($entry->published_at)->not->toBeNull();

    $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram', ['status' => 'maintenance', 'reason' => 'Planned work tonight'], superAdminHeaders($this->admin))->assertOk();
    $this->artisan('super-admin:watch-channels')->assertSuccessful();
    expect($status('telegram'))->toBe('maintenance');
});

it('tells the owners and admins using a channel when it is paused and when it is back', function (): void {
    Notification::fake();
    $unaffected = Workspace::factory()->create()->owner;
    ChannelAccount::query()->create(['workspace_id' => $this->workspace->id, 'kind' => 'telegram', 'name' => 'Bot', 'external_id' => '1', 'webhook_secret' => 'x']);
    $set = fn (string $status, ?string $message = null) => $this->patchJson('/api/super-admin/v1/system/channel-settings/telegram', ['status' => $status, 'message' => $message, 'reason' => 'Telegram has an outage'], $this->headers)->assertOk();

    $set('maintenance', 'Telegram is having trouble.');
    $set('disabled');
    Notification::assertSentToTimes($this->member, ChannelPaused::class, 1);
    Notification::assertSentTo($this->member, ChannelPaused::class, fn (ChannelPaused $alert): bool => str_starts_with((string) $alert->body, 'Telegram is having trouble.'));

    $set('enabled');
    Notification::assertSentToTimes($this->member, ChannelResumed::class, 1);
    Notification::assertNothingSentTo($unaffected);
});
