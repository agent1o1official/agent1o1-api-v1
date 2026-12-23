<?php

declare(strict_types=1);

use App\Models\Auth\User;
use App\Models\Notifications\Announcement;
use App\Models\Notifications\AnnouncementDismissal;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    Passport::actingAs($this->user);
});

/** Publish a changelog entry. */
function publishedEntry(string $slug, string $status = 'published'): ChangelogEntry
{
    return ChangelogEntry::query()->create(['slug' => $slug, 'title' => $slug, 'summary' => 'News.', 'body' => 'News.', 'category' => 'feature', 'visibility' => 'public', 'status' => $status, 'published_at' => now()->subMinute()]);
}

it('marks one changelog entry read once, then the rest, for that member only', function (): void {
    $first = publishedEntry('first');
    publishedEntry('second');
    publishedEntry('third');

    $this->putJson("/api/v1/changelog-reads/{$first->id}")->assertOk()->assertJsonPath('data.unread', 2);
    $readAt = ChangelogRead::query()->sole()->getAttribute('read_at');
    $this->travel(5)->minutes();
    $this->putJson("/api/v1/changelog-reads/{$first->id}")->assertOk()->assertJsonPath('data.unread', 2);
    $this->postJson('/api/v1/changelog-reads')->assertOk()->assertJsonPath('data.unread', 0);

    expect(ChangelogRead::query()->where('user_id', $this->user->id)->count())->toBe(3)
        ->and(ChangelogRead::query()->where('changelog_entry_id', $first->id)->sole()->getAttribute('read_at'))->toEqual($readAt);

    Passport::actingAs(User::factory()->create());
    $this->getJson('/api/v1/changelog-reads')->assertJsonPath('data.unread', 3);
});

it('answers 404 when marking a changelog draft read', function (): void {
    $draft = publishedEntry('draft', 'draft');

    $this->putJson("/api/v1/changelog-reads/{$draft->id}")->assertNotFound();

    expect(ChangelogRead::query()->count())->toBe(0);
});

it('closes an announcement for good, unless it is one that must stay', function (): void {
    $closable = Announcement::query()->create(['title' => 'New app', 'published_at' => now()]);
    $permanent = Announcement::query()->create(['title' => 'Maintenance', 'dismissible' => false, 'published_at' => now()]);

    $this->deleteJson("/api/v1/announcements/{$closable->id}")->assertNoContent();
    $this->deleteJson("/api/v1/announcements/{$permanent->id}")->assertNoContent();

    expect(AnnouncementDismissal::query()->pluck('announcement_id')->all())->toBe([$closable->id]);
    $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $permanent->id);
});
