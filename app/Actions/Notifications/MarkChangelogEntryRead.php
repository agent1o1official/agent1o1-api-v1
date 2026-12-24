<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\ChangelogRead;

/** Mark one changelog entry read for a member. */
final readonly class MarkChangelogEntryRead
{
    /** Mark it, keeping when it was first read. */
    public function handle(User $user, string $entryId): void
    {
        ChangelogRead::query()->firstOrCreate(['changelog_entry_id' => $entryId, 'user_id' => $user->id], ['read_at' => now()]);
    }
}
