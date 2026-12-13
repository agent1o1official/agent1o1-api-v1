<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Workspaces\Workspace;
use App\Notifications\Admin\BroadcastMessage;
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

it('shows a published announcement to its audience until they close it', function (): void {
    $id = $this->postJson('/api/super-admin/v1/announcements', ['title' => 'Planned maintenance Sunday', 'audience' => ['user_ids' => [$this->member->id]]], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("/api/super-admin/v1/announcements/{$id}/publish", [], $this->headers)->assertOk();

    Passport::actingAs($this->member);
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonPath('data.0.title', 'Planned maintenance Sunday');
    $this->deleteJson("/api/v1/announcements/{$id}")->assertNoContent();
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');

    Passport::actingAs(User::factory()->create());
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');
});

it('sends a campaign once to everyone previewed, refusing a stale count', function (): void {
    Notification::fake();
    User::factory()->count(2)->create();
    $id = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Launch', 'subject' => 'Orb is here', 'body' => 'Meet Orb.'], $this->headers)->assertCreated()->json('data.id');

    $count = $this->getJson("/api/super-admin/v1/broadcasts/{$id}/preview", $this->headers)->assertOk()->json('data.count');
    expect($count)->toBe(3);

    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/start", stepUp($this->admin, ['expected_count' => 99]), $this->headers)->assertStatus(409);
    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/start", stepUp($this->admin, ['expected_count' => 3]), $this->headers)->assertOk();

    Notification::assertSentTimes(BroadcastMessage::class, 3);
    expect(BroadcastCampaign::query()->findOrFail($id)->status)->toBe('sent');
    $this->patchJson("/api/super-admin/v1/broadcasts/{$id}", ['name' => 'Changed'], $this->headers)->assertStatus(409);
});

it('publishes a changelog entry for visitors and counts what a member has not read', function (): void {
    $id = $this->postJson('/api/super-admin/v1/changelog', ['slug' => 'orb-launch', 'title' => 'Orb', 'summary' => 'Meet Orb', 'body' => 'Long text'], $this->headers)->assertCreated()->json('data.id');
    $this->getJson('/api/v1/changelog')->assertOk()->assertJsonCount(0, 'data.data');

    $this->postJson("/api/super-admin/v1/changelog/{$id}/publish", [], $this->headers)->assertOk();
    $this->getJson('/api/v1/changelog')->assertOk()->assertJsonPath('data.data.0.slug', 'orb-launch');
    $this->getJson('/api/v1/changelog/orb-launch')->assertOk()->assertJsonPath('data.body', 'Long text');

    Passport::actingAs($this->member);
    $this->getJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 1);
    $this->postJson('/api/v1/changelog-reads')->assertOk();
    $this->getJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 0);
});

it('publishes a scheduled entry once its time comes', function (): void {
    $entry = ChangelogEntry::query()->create(['slug' => 'later', 'title' => 'Later', 'summary' => 'S', 'body' => 'B']);
    $this->postJson("/api/super-admin/v1/changelog/{$entry->id}/publish", ['at' => now()->addHour()->toIso8601String()], $this->headers)->assertOk()->assertJsonPath('data.status', 'scheduled');

    $this->travel(2)->hours();
    $this->artisan('super-admin:growth-due')->assertSuccessful();

    expect($entry->refresh()->getAttribute('status'))->toBe('published');
});
