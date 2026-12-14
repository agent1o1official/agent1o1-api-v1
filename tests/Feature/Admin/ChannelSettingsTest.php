<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Channels\ChannelInterest;
use App\Models\Workspaces\Workspace;
use App\Notifications\Channels\ChannelOpened;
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

    Notification::assertSentTo($this->member, ChannelOpened::class);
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
