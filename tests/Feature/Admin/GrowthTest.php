<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Auth\AuthEvent;
use App\Enums\Notifications\NotificationType;
use App\Events\Notifications\AnnouncementsChanged;
use App\Jobs\Admin\SendBroadcastJob;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use App\Models\Workspaces\Workspace;
use App\Notifications\Admin\BroadcastMessage;
use App\Services\Notifications\InboxChannel;
use Database\Seeders\ChangelogEntrySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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

it('tells open apps to refetch announcements when a live one changes, but not while it is a draft', function (): void {
    Event::fake([AnnouncementsChanged::class]);

    $id = $this->postJson('/api/super-admin/v1/announcements', ['title' => 'Draft'], $this->headers)->assertCreated()->json('data.id');
    $this->patchJson("/api/super-admin/v1/announcements/{$id}", ['title' => 'Still a draft'], $this->headers)->assertOk();

    Event::assertNotDispatched(AnnouncementsChanged::class);

    $this->postJson("/api/super-admin/v1/announcements/{$id}/publish", [], $this->headers)->assertOk();
    $this->patchJson("/api/super-admin/v1/announcements/{$id}", ['title' => 'Live and edited'], $this->headers)->assertOk();
    $this->postJson("/api/super-admin/v1/announcements/{$id}/end", [], $this->headers)->assertOk();
    $this->deleteJson("/api/super-admin/v1/announcements/{$id}", [], $this->headers)->assertNoContent();

    Event::assertDispatchedTimes(AnnouncementsChanged::class, 4);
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

it('stops a campaign for the day at the daily limit and carries on later', function (): void {
    Notification::fake();
    config()->set('super_admin_security.limits.broadcast_daily_limit', 2);
    User::factory()->count(2)->create();
    $id = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Launch', 'subject' => 'Orb is here', 'body' => 'Meet Orb.'], $this->headers)->assertCreated()->json('data.id');

    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/start", stepUp($this->admin, ['expected_count' => 3]), $this->headers)->assertOk();

    Notification::assertSentTimes(BroadcastMessage::class, 2);
    expect(BroadcastCampaign::query()->findOrFail($id)->status)->toBe('sending');

    $this->travelTo(now()->addDay()->startOfDay()->addMinute());
    $this->artisan('super-admin:growth-due')->assertSuccessful();
    Notification::assertSentTimes(BroadcastMessage::class, 3);
    expect(BroadcastCampaign::query()->findOrFail($id)->status)->toBe('sent');
});

it('lets campaigns sending at the same time share the per-second rate instead of each using all of it', function (): void {
    Notification::fake();
    Queue::fake([SendBroadcastJob::class]);
    config()->set('super_admin_security.limits.broadcast_per_second', 5);
    $first = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'One', 'subject' => 'One', 'body' => 'Hi.'], $this->headers)->assertCreated()->json('data.id');
    $second = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Two', 'subject' => 'Two', 'body' => 'Hi.'], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("/api/super-admin/v1/broadcasts/{$first}/start", stepUp($this->admin, ['expected_count' => 1]), $this->headers)->assertOk();
    $this->postJson("/api/super-admin/v1/broadcasts/{$second}/start", stepUp($this->admin, ['expected_count' => 1]), $this->headers)->assertOk();

    new SendBroadcastJob($first)->handle();
    new SendBroadcastJob($second)->handle();

    Notification::assertSentTimes(BroadcastMessage::class, 1);
    Queue::assertPushed(SendBroadcastJob::class, fn (SendBroadcastJob $job): bool => $job->campaignId === $second);

    $this->travel(11)->seconds();
    new SendBroadcastJob($second)->handle();
    Notification::assertSentTimes(BroadcastMessage::class, 2);
});

it('sends a campaign only by its channel, skipping people who opted out of marketing and, by email, unverified addresses', function (): void {
    Notification::fake();
    $optedOut = User::factory()->create(['marketing_opted_out_at' => now()]);
    $unverified = User::factory()->unverified()->create();
    $id = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Tips', 'subject' => 'Five tips', 'body' => 'A long article.', 'channel' => 'in_app', 'notification_summary' => 'Five quick tips'], $this->headers)->assertCreated()->json('data.id');

    expect($this->getJson("/api/super-admin/v1/broadcasts/{$id}/preview", $this->headers)->json('data.count'))->toBe(2);
    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/start", stepUp($this->admin, ['expected_count' => 2]), $this->headers)->assertOk();

    Notification::assertSentTo($this->member, BroadcastMessage::class, fn (BroadcastMessage $message, array $channels): bool => $channels === [InboxChannel::class] && $message->toInbox($this->member)['body'] === 'Five quick tips');
    Notification::assertSentTo($unverified, BroadcastMessage::class);
    Notification::assertNotSentTo($optedOut, BroadcastMessage::class);

    $email = BroadcastCampaign::query()->create(['name' => 'Mail', 'subject' => 'News', 'body' => 'News.', 'category' => 'marketing', 'channel' => 'email']);
    expect(new BroadcastMessage($email)->via($unverified))->toBe([])
        ->and(new BroadcastMessage($email)->via($this->member))->toBe(['mail']);
});

it('reaches only people with no sign-in and no run for the inactive days asked', function (): void {
    $quiet = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->member->forceFill(['created_at' => now()->subDays(60)])->save();
    AuthEventLog::query()->create(['user_id' => $this->member->id, 'email' => $this->member->email, 'event' => AuthEvent::LoggedIn]);
    $id = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Miss you', 'subject' => 'Come back', 'body' => 'Hi.', 'audience' => ['inactive_days' => 30]], $this->headers)->assertCreated()->json('data.id');

    $this->getJson("/api/super-admin/v1/broadcasts/{$id}/preview", $this->headers)->assertOk()
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.sample.0.id', $quiet->id);
});

it('picks a campaign up again when its worker died mid-send', function (): void {
    Notification::fake();
    $campaign = BroadcastCampaign::query()->create(['name' => 'Launch', 'subject' => 'Orb', 'body' => 'Hi.', 'category' => 'marketing', 'status' => 'sending']);
    $campaign->getConnection()->table('broadcast_recipients')->insert([
        ['id' => (string) Str::uuid7(), 'campaign_id' => $campaign->id, 'user_id' => $this->member->id, 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->travel(20)->minutes();
    $this->artisan('super-admin:growth-due')->assertSuccessful();

    Notification::assertSentTo($this->member, BroadcastMessage::class);
    expect($campaign->refresh()->status)->toBe('sent');
});

it('lets a member switch marketing off everywhere, and leaving product news by email does too', function (): void {
    Passport::actingAs($this->member);
    $this->getJson('/api/v1/communication-preferences')->assertOk()->assertJsonPath('data.marketing', true);
    $this->patchJson('/api/v1/communication-preferences', ['marketing' => false])->assertOk()->assertJsonPath('data.marketing', false);
    $this->patchJson('/api/v1/communication-preferences', ['marketing' => true])->assertOk()->assertJsonPath('data.marketing', true);

    $this->post(URL::signedRoute('internal.notifications.unsubscribe', ['user' => $this->member->id, 'event' => NotificationType::ProductNews->value]))->assertOk();
    expect($this->member->refresh()->marketing_opted_out_at)->not->toBeNull();
});

it('writes a campaign email from Markdown in the branded layout, dropping raw HTML', function (): void {
    $campaign = BroadcastCampaign::query()->create(['name' => 'Launch', 'subject' => 'Orb is here', 'body' => "## Meet Orb\n\n- Reads your apps\n\n<script>alert(1)</script> [Try it](javascript:alert(1))", 'category' => 'marketing']);
    $html = (string) new BroadcastMessage($campaign)->toMail(User::factory()->create())->render();

    expect($html)->toMatch('/<h2[^>]*>Meet Orb<\/h2>/')->toMatch('/<li[^>]*>Reads your apps<\/li>/')->toContain('Unsubscribe')
        ->not->toContain('<script>')->not->toContain('javascript:alert');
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

it('seeds sample changelog entries readers can see, once however often it runs', function (): void {
    $this->seed(ChangelogEntrySeeder::class);
    $this->seed(ChangelogEntrySeeder::class);

    expect(ChangelogEntry::query()->count())->toBe(3);
    $this->getJson('/api/v1/changelog')->assertOk()->assertJsonCount(3, 'data.data')->assertJsonPath('data.data.0.slug', 'welcome-to-the-changelog');
});

it('marks one changelog entry read at a time, and takes the breaking, deprecation and security categories', function (): void {
    $this->postJson('/api/super-admin/v1/changelog', ['slug' => 'bad', 'title' => 'Bad', 'summary' => 'x', 'body' => 'x', 'category' => 'rumour'], $this->headers)->assertUnprocessable();
    $ids = collect(['breaking', 'security'])->map(function (string $category): string {
        $id = $this->postJson('/api/super-admin/v1/changelog', ['slug' => $category, 'title' => ucfirst($category), 'summary' => 'x', 'body' => 'x', 'category' => $category], $this->headers)->assertCreated()->json('data.id');
        $this->postJson("/api/super-admin/v1/changelog/{$id}/publish", [], $this->headers)->assertOk();

        return $id;
    });

    Passport::actingAs($this->member);
    $this->putJson("/api/v1/changelog-reads/{$ids[0]}")->assertOk()->assertJsonPath('data.unread', 1);
    $this->putJson('/api/v1/changelog-reads/'.Str::uuid())->assertNotFound();
});

it('publishes a scheduled entry once its time comes', function (): void {
    $entry = ChangelogEntry::query()->create(['slug' => 'later', 'title' => 'Later', 'summary' => 'S', 'body' => 'B']);
    $this->postJson("/api/super-admin/v1/changelog/{$entry->id}/publish", ['at' => now()->addHour()->toIso8601String()], $this->headers)->assertOk()->assertJsonPath('data.status', 'scheduled');

    $this->postJson("/api/super-admin/v1/changelog/{$entry->id}/publish", ['at' => now()->subHour()->toIso8601String()], $this->headers)->assertJsonValidationErrors('at');
    $due = now()->addHour()->startOfSecond();

    $this->travel(2)->hours();
    $this->artisan('super-admin:growth-due')->assertSuccessful();

    expect($entry->refresh()->getAttribute('status'))->toBe('published')
        ->and($entry->published_at?->getTimestamp())->toBe($due->getTimestamp())
        ->and(SuperAdminAuditLog::query()->where('action', 'changelog.published')->where('actor_label', 'scheduler')->exists())->toBeTrue();
});

it('makes a slug from the title, and keeps it fixed once the entry is published', function (): void {
    $first = $this->postJson('/api/super-admin/v1/changelog', ['title' => 'Orb gets voice', 'summary' => 'S', 'body' => 'B'], $this->headers)->assertCreated()->assertJsonPath('data.slug', 'orb-gets-voice')->json('data.id');
    $this->postJson('/api/super-admin/v1/changelog', ['title' => 'Orb gets voice', 'summary' => 'S', 'body' => 'B'], $this->headers)->assertCreated()->assertJsonPath('data.slug', 'orb-gets-voice-2');

    $this->patchJson("/api/super-admin/v1/changelog/{$first}", ['slug' => 'voice'], $this->headers)->assertOk()->assertJsonPath('data.slug', 'voice');
    $this->postJson("/api/super-admin/v1/changelog/{$first}/publish", [], $this->headers)->assertOk();
    $this->patchJson("/api/super-admin/v1/changelog/{$first}", ['slug' => 'other'], $this->headers)->assertJsonValidationErrors('slug');
});

it('filters the changelog by category, area, pinned and words, and says which entries a member has read', function (): void {
    $fix = ChangelogEntry::query()->create(['slug' => 'fix', 'title' => 'Faster runs', 'summary' => 'S', 'body' => 'Runs start sooner.', 'category' => 'fix', 'areas' => ['workflows'], 'status' => 'published', 'published_at' => now()->subDay()]);
    ChangelogEntry::query()->create(['slug' => 'new', 'title' => 'Orb voice', 'summary' => 'S', 'body' => 'Talk to **Orb**.', 'category' => 'feature', 'areas' => ['orb'], 'is_pinned' => true, 'status' => 'published', 'published_at' => now()->subHour()]);

    $this->getJson('/api/v1/changelog?category=fix')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.slug', 'fix')->assertJsonPath('data.data.0.category_label', 'Fix')->assertJsonPath('data.data.0.is_read', null);
    $this->getJson('/api/v1/changelog?area=orb')->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.slug', 'new')->assertJsonPath('data.data.0.areas', ['orb']);
    $this->getJson('/api/v1/changelog?pinned=1')->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.slug', 'new');
    $this->getJson('/api/v1/changelog?q=sooner')->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.slug', 'fix');
    $this->getJson('/api/v1/changelog?category=rumour')->assertJsonValidationErrors('category');
    $this->getJson('/api/v1/changelog/new')->assertOk()->assertJsonPath('data.body_html', "<p>Talk to <strong>Orb</strong>.</p>\n");

    Passport::actingAs($this->member);
    $this->putJson("/api/v1/changelog-reads/{$fix->id}")->assertOk();
    $this->getJson('/api/v1/changelog')->assertJsonPath('data.data.0.is_read', false)->assertJsonPath('data.data.1.is_read', true);
});

it('lists who a campaign reached, recalls it from bells and refuses to stop a finished one', function (): void {
    $this->postJson('/api/super-admin/v1/broadcasts/audience/preview', ['audience' => ['user_ids' => [$this->member->id]]], $this->headers)->assertOk()->assertJsonPath('data.count', 1);
    $id = $this->postJson('/api/super-admin/v1/broadcasts', ['name' => 'Launch', 'subject' => 'Orb is here', 'body' => 'Meet Orb.', 'audience' => ['user_ids' => [$this->member->id]]], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/start", stepUp($this->admin, ['expected_count' => 1]), $this->headers)->assertOk();

    $this->getJson("/api/super-admin/v1/broadcasts/{$id}/recipients", $this->headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.status', 'sent');
    expect($this->member->notifications()->count())->toBe(1);

    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/recall", ['reason' => 'Sent with the wrong link'], $this->headers)->assertOk()->assertJsonPath('data.removed', 1);
    expect($this->member->notifications()->count())->toBe(0);

    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/cancel", ['reason' => 'Trying to stop it late'], $this->headers)->assertStatus(409);
    $this->postJson("/api/super-admin/v1/broadcasts/{$id}/retry-failed", stepUp($this->admin), $this->headers)->assertOk()->assertJsonPath('data.retrying', 0);
});

it('makes the app read-only for members during a blocking maintenance window', function (): void {
    $id = $this->postJson('/api/super-admin/v1/announcements', ['type' => 'maintenance', 'title' => 'Database upgrade', 'blocks_writes' => true, 'starts_at' => now()->subMinute()->toIso8601String(), 'ends_at' => now()->addHour()->toIso8601String()], $this->headers)->assertCreated()->json('data.id');
    $this->postJson('/api/super-admin/v1/announcements', ['type' => 'banner', 'title' => 'Hello', 'blocks_writes' => true], $this->headers)->assertUnprocessable();
    $this->getJson("/api/super-admin/v1/announcements/{$id}", $this->headers)->assertOk()->assertJsonPath('data.blocks_writes', true);

    Passport::actingAs($this->member);
    $this->postJson('/api/v1/changelog-reads')->assertOk();

    $this->postJson("/api/super-admin/v1/announcements/{$id}/publish", [], $this->headers)->assertOk();
    Passport::actingAs($this->member);
    $this->postJson('/api/v1/changelog-reads')->assertStatus(503)->assertHeader('Retry-After');
    $this->getJson('/api/v1/changelog-reads')->assertOk();
    $this->patchJson('/api/v1/communication-preferences', ['marketing' => false])->assertOk();
});

it('announces planned maintenance before it starts, saying it will pause changes, but keeps a planned banner back', function (): void {
    $window = ['starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDay()->addHour()->toIso8601String()];

    foreach ([
        ['type' => 'maintenance', 'title' => 'Database upgrade', 'blocks_writes' => true, 'read_only_message' => 'Back at noon.', ...$window],
        ['type' => 'banner', 'title' => 'Webinar', ...$window],
    ] as $announcement) {
        $id = $this->postJson('/api/super-admin/v1/announcements', $announcement, $this->headers)->assertCreated()->json('data.id');
        $this->postJson("/api/super-admin/v1/announcements/{$id}/publish", [], $this->headers)->assertOk();
    }

    Passport::actingAs($this->member);
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Database upgrade')
        ->assertJsonPath('data.0.blocks_writes', true)
        ->assertJsonPath('data.0.read_only_message', 'Back at noon.');
    $this->postJson('/api/v1/changelog-reads')->assertOk();

    $this->travel(2)->days();
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');
});

it('shows an entry only to its audience, files it under areas and archives it', function (): void {
    $other = Workspace::factory()->create()->owner;
    $id = $this->postJson('/api/super-admin/v1/changelog', ['slug' => 'pro-only', 'title' => 'For you', 'summary' => 'S', 'body' => '**Bold** <script>x</script>', 'areas' => ['orb'], 'audience' => ['user_ids' => [$this->member->id]]], $this->headers)->assertCreated()->json('data.id');
    $this->postJson("/api/super-admin/v1/changelog/{$id}/publish", [], $this->headers)->assertOk();

    $this->postJson('/api/super-admin/v1/changelog/preview', ['body' => '**Bold** <script>x</script>'], $this->headers)->assertOk()->assertJsonPath('data.html', "<p><strong>Bold</strong> x</p>\n");
    $this->getJson('/api/super-admin/v1/changelog/areas', $this->headers)->assertOk()->assertJsonFragment(['area' => 'orb', 'entries' => 1]);

    Passport::actingAs($this->member);
    $this->getJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 1);
    Passport::actingAs($other);
    $this->getJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 0);

    $this->postJson("/api/super-admin/v1/changelog/{$id}/archive", [], $this->headers)->assertOk()->assertJsonPath('data.status', 'archived');
    Passport::actingAs($this->member);
    $this->getJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 0);
});

it('points readers at the newest major release and publishes the changelog as RSS and JSON feeds', function (): void {
    ChangelogEntry::query()->create(['slug' => 'small-fix', 'title' => 'Small fix', 'summary' => 'Fixed a typo', 'body' => 'Typo', 'status' => 'published', 'published_at' => now()->subDay()]);
    $major = ChangelogEntry::query()->create(['slug' => 'orb-2', 'title' => 'Orb 2 & more', 'summary' => 'A big one', 'body' => '**New** Orb', 'is_major' => true, 'status' => 'published', 'published_at' => now()->subDays(2)]);
    ChangelogEntry::query()->create(['slug' => 'members-only', 'title' => 'Members', 'summary' => 'Inside', 'body' => 'x', 'visibility' => 'authenticated', 'status' => 'published', 'published_at' => now()->subHour()]);

    $this->getJson('/api/v1/changelog/latest-major')->assertOk()->assertJsonPath('data.entry.slug', 'orb-2')->assertJsonPath('data.read', false);

    $rss = $this->get('/api/v1/changelog/feed.rss')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=utf-8')->getContent();
    expect($rss)->toContain('<title>Orb 2 &amp; more</title>')->not->toContain('Members');

    $this->get('/api/v1/changelog/feed.json')->assertOk()->assertJsonPath('version', 'https://jsonfeed.org/version/1.1')->assertJsonCount(2, 'items')->assertJsonPath('items.1.id', $major->id);
});

it('leaves a live changelog entry as it is when it is published again', function (): void {
    $this->freezeSecond();
    $entry = ChangelogEntry::query()->create(['slug' => 'live', 'title' => 'Live', 'summary' => 'S', 'body' => 'B', 'status' => 'published', 'published_at' => now()->subMonth()]);

    $this->postJson("/api/super-admin/v1/changelog/{$entry->id}/publish", [], $this->headers)->assertOk()->assertJsonPath('data.status', 'published');

    expect($entry->refresh()->published_at?->equalTo(now()->subMonth()))->toBeTrue()
        ->and(SuperAdminAuditLog::query()->where('action', 'changelog.published')->exists())->toBeFalse();
});

it('returns 409 when a live changelog entry is scheduled, so readers keep seeing it', function (): void {
    $entry = ChangelogEntry::query()->create(['slug' => 'live', 'title' => 'Live', 'summary' => 'S', 'body' => 'B', 'status' => 'published', 'published_at' => now()->subDay()]);

    $this->postJson("/api/super-admin/v1/changelog/{$entry->id}/publish", ['at' => now()->addWeek()->toIso8601String()], $this->headers)
        ->assertConflict()->assertJsonPath('message', 'This entry is already published. Unpublish it before scheduling it.');

    $this->getJson('/api/v1/changelog/live')->assertOk();
    expect($entry->refresh()->scheduled_for)->toBeNull();
});

it('returns 401 on the changelog for a sign-in that no longer works', function (string $path): void {
    ChangelogEntry::query()->create(['slug' => 'orb-2', 'title' => 'Orb 2', 'summary' => 'S', 'body' => 'B', 'is_major' => true, 'status' => 'published', 'published_at' => now()->subDay()]);

    $this->withToken('no-longer-valid')->getJson($path)->assertUnauthorized();
})->with(['list' => '/api/v1/changelog', 'entry' => '/api/v1/changelog/orb-2', 'newest major release' => '/api/v1/changelog/latest-major']);

it('shows a member with a working sign-in the changelog entries meant for members', function (): void {
    createPasswordClient();
    $member = User::factory()->create(['password' => 'Str0ng-Passw0rd!']);
    ChangelogEntry::query()->create(['slug' => 'members-only', 'title' => 'Members', 'summary' => 'S', 'body' => 'B', 'visibility' => 'authenticated', 'status' => 'published', 'published_at' => now()->subDay()]);
    $token = (string) $this->postJson('/api/v1/auth/login', ['email' => $member->email, 'password' => 'Str0ng-Passw0rd!'])->json('data.tokens.access_token');
    Auth::forgetGuards();

    $this->withToken($token)->getJson('/api/v1/changelog')->assertOk()->assertJsonPath('data.data.0.slug', 'members-only')->assertJsonPath('data.data.0.is_read', false);
});

it('filters the admin changelog by status, category and words, with how many people read each entry', function (): void {
    $live = ChangelogEntry::query()->create(['slug' => 'live', 'title' => 'Faster runs', 'version' => '2.4', 'summary' => 'S', 'body' => 'B', 'category' => 'fix', 'status' => 'published', 'published_at' => now()->subDay()]);
    ChangelogEntry::query()->create(['slug' => 'draft', 'title' => '100% new', 'summary' => 'S', 'body' => 'B', 'category' => 'feature', 'status' => 'draft']);
    ChangelogRead::query()->create(['changelog_entry_id' => $live->id, 'user_id' => $this->member->id, 'read_at' => now()]);

    $list = fn (string $query) => $this->getJson("/api/super-admin/v1/changelog?{$query}", $this->headers);

    $list('status=draft')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.slug', 'draft')->assertJsonPath('data.data.0.reads_count', 0);
    $list('category=fix')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.slug', 'live')->assertJsonPath('data.data.0.reads_count', 1);
    $list('q=faster')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.slug', 'live');
    $list('q=2.4')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.slug', 'live');
    $list('q=%25')->assertOk()->assertJsonMissing(['slug' => 'live']);
    $list('status=rumour&category=rumour')->assertJsonValidationErrors(['status', 'category']);
    $this->getJson("/api/super-admin/v1/changelog/{$live->id}", $this->headers)->assertOk()->assertJsonPath('data.reads_count', 1);
});

it('puts the version and the full text of an entry in the changelog feeds', function (): void {
    ChangelogEntry::query()->create(['slug' => 'orb-2', 'title' => 'Orb & more', 'version' => '2.4', 'summary' => 'S', 'body' => 'Meet **Orb** <script>x</script> and `]]>`', 'status' => 'published', 'published_at' => now()->subDay()]);

    $rss = simplexml_load_string((string) $this->get('/api/v1/changelog/feed.rss')->assertOk()->getContent());

    expect((string) $rss->channel->item->title)->toBe('2.4: Orb & more')
        ->and((string) $rss->channel->item->children('content', true)->encoded)->toBe("<p>Meet <strong>Orb</strong> x and <code>]]&gt;</code></p>\n");
    $this->get('/api/v1/changelog/feed.json')->assertOk()->assertJsonPath('items.0.title', '2.4: Orb & more');
});
