<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\Announcement;
use App\Models\Notifications\AnnouncementDismissal;
use Illuminate\Database\Eloquent\Builder;

/** The announcements a person should see now: published, not over, for their audience, and not closed by them; planned maintenance shows before it starts. */
final readonly class Announcements
{
    public function __construct(private Audiences $audiences) {}

    /**
     * Get them.
     *
     * @return list<Announcement>
     */
    public function for(User $user): array
    {
        $dismissed = AnnouncementDismissal::query()->where('user_id', $user->id)->pluck('announcement_id')->all();

        return array_values(Announcement::query()->whereNotNull('published_at')
            ->where(fn (Builder $query): Builder => $query->where('type', 'maintenance')->orWhereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->whereNotIn('id', $dismissed)->latest('published_at')->get()
            ->filter(fn (Announcement $announcement): bool => $this->audiences->matches($user, $announcement->audience))->all());
    }
}
