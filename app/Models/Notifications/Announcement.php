<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A banner or maintenance notice shown in the app to everyone, or to an audience, for a while.
 *
 * @property ?array<string, mixed> $audience
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $ends_at
 * @property ?CarbonImmutable $published_at
 */
#[Fillable(['type', 'severity', 'title', 'body', 'cta_label', 'cta_url', 'dismissible', 'audience', 'starts_at', 'ends_at', 'published_at'])]
class Announcement extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['dismissible' => 'boolean', 'audience' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime'];
    }
}
