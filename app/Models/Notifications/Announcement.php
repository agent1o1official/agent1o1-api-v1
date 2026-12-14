<?php

declare(strict_types=1);

namespace App\Models\Notifications;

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

    /** Forget the cached maintenance window whenever an announcement changes. */
    protected static function booted(): void
    {
        static::saved(fn (): bool => Cache::forget('maintenance.blocking_window'));
        static::deleted(fn (): bool => Cache::forget('maintenance.blocking_window'));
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
