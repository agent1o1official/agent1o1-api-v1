<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Events\Notifications\AnnouncementsChanged;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A banner or maintenance notice shown in the app to everyone, or to an audience, for a while.
 *
 * @property ?array<string, mixed> $audience
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $ends_at
 * @property ?CarbonImmutable $published_at
 * @property string $title
 * @property bool $blocks_writes
 * @property ?string $read_only_message
 */
#[Fillable(['type', 'severity', 'title', 'body', 'cta_label', 'cta_url', 'dismissible', 'audience', 'starts_at', 'ends_at', 'published_at', 'blocks_writes', 'read_only_message'])]
class Announcement extends Model
{
    use HasUuids;

    /** Forget the cached maintenance window whenever an announcement changes, and tell open apps when a live one does. */
    protected static function booted(): void
    {
        static::saved(function (Announcement $announcement): void {
            Cache::forget('maintenance.blocking_window');

            if ($announcement->published_at !== null || $announcement->getOriginal('published_at') !== null) {
                event(new AnnouncementsChanged);
            }
        });
        static::deleted(function (Announcement $announcement): void {
            Cache::forget('maintenance.blocking_window');

            if ($announcement->published_at !== null) {
                event(new AnnouncementsChanged);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dismissible' => 'boolean', 'audience' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime', 'blocks_writes' => 'boolean'];
    }
}
