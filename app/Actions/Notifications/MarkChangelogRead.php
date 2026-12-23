<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\ChangelogRead;
use App\Services\Notifications\ChangelogFeed;

/** Mark every changelog entry a member can see read. */
final readonly class MarkChangelogRead
{
    public function __construct(private ChangelogFeed $feed, private MarkChangelogEntryRead $markEntryRead) {}

    /** Mark those not read yet. */
    public function handle(User $user): void
    {
        $unread = $this->feed->visible($user)
            ->whereNotIn('id', ChangelogRead::query()->where('user_id', $user->id)->select('changelog_entry_id'))
            ->get(['id']);

        foreach ($unread as $entry) {
            $this->markEntryRead->handle($user, $entry->id);
        }
    }
}
