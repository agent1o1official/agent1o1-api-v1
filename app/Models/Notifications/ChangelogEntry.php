<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One "what's new" entry; readers only see it once published.
 *
 * @property ?array<string, mixed> $audience
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property string $category
 * @property ?list<string> $areas
 * @property ?string $cover_image_url
 * @property ?CarbonImmutable $published_at
 * @property ?CarbonImmutable $scheduled_for
 */
#[Fillable(['slug', 'version', 'title', 'summary', 'body', 'cover_image_url', 'category', 'visibility', 'is_pinned', 'is_major', 'status', 'published_at', 'scheduled_for', 'areas', 'audience', 'archived_at'])]
class ChangelogEntry extends Model
{
    use HasUuids;

    /** Where an entry can be on its way to readers. */
    public const array STATUSES = ['draft', 'scheduled', 'published', 'archived'];

    /** The categories an entry can have, with what readers see for each. */
    public const array CATEGORIES = [
        'feature' => 'New feature',
        'improvement' => 'Improvement',
        'fix' => 'Fix',
        'announcement' => 'Announcement',
        'breaking' => 'Breaking change',
        'deprecation' => 'Deprecation',
        'security' => 'Security',
    ];

    /** Get a slug from the title that no other entry uses. */
    public static function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 110, '') ?: 'update';
        $slug = $base;
        $suffix = 2;

        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /**
     * Get who has read the entry.
     *
     * @return HasMany<ChangelogRead, $this>
     */
    public function reads(): HasMany
    {
        return $this->hasMany(ChangelogRead::class);
    }

    /** Get what readers see for the category. */
    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? Str::headline($this->category);
    }

    /** Get the markdown body as safe HTML: raw HTML is dropped and unsafe links are removed. */
    public function bodyHtml(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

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
