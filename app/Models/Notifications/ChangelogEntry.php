<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One "what's new" entry; readers only see it once published.
 *
 * @property ?array<string, mixed> $audience
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property string $category
 * @property ?string $cover_image_url
 * @property ?CarbonImmutable $published_at
 * @property ?CarbonImmutable $scheduled_for
 */
#[Fillable(['slug', 'version', 'title', 'summary', 'body', 'cover_image_url', 'category', 'visibility', 'is_pinned', 'is_major', 'status', 'published_at', 'scheduled_for', 'areas', 'audience', 'archived_at'])]
class ChangelogEntry extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_pinned' => 'boolean', 'is_major' => 'boolean', 'published_at' => 'datetime', 'scheduled_for' => 'datetime', 'areas' => 'array', 'audience' => 'array', 'archived_at' => 'datetime'];
    }
}
