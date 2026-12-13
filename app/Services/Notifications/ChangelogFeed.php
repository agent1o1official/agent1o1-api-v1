<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\ChangelogEntry;
use App\Models\Notifications\ChangelogRead;
use Illuminate\Database\Eloquent\Builder;

/** What a reader may see of the changelog: visitors only public entries, members also the ones for signed-in people. */
final readonly class ChangelogFeed
{
    /**
     * Get the published entries a reader may see, pinned then newest first.
     *
     * @return Builder<ChangelogEntry>
     */
    public function visible(?User $reader): Builder
    {
        return ChangelogEntry::query()->where('status', 'published')->where('published_at', '<=', now())
            ->whereIn('visibility', $reader instanceof User ? ['public', 'authenticated'] : ['public'])
            ->orderByDesc('is_pinned')->latest('published_at');
    }

    /** Count the entries a member hasn't read. */
    public function unread(User $reader): int
    {
        return $this->visible($reader)->whereNotIn('id', ChangelogRead::query()->where('user_id', $reader->id)->select('changelog_entry_id'))->count();
    }
}
