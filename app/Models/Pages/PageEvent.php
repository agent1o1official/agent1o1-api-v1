<?php

declare(strict_types=1);

namespace App\Models\Pages;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One visitor doing one thing on a page on one day (a view, a start, a badge click), counted once per visitor per day.
 *
 * @property string $type
 * @property string $variant
 * @property CarbonImmutable $day
 * @property-read Page $page
 */
#[Fillable(['page_id', 'variant', 'type', 'visitor_hash', 'day', 'created_at'])]
class PageEvent extends Model
{
    use HasUuids;

    public const string VIEW = 'view';

    public const string START = 'start';

    public const string BADGE_CLICK = 'badge_click';

    /** The events a visitor's browser may report; views are counted by the page itself. */
    public const array REPORTABLE = [self::START, self::BADGE_CLICK];

    public const ?string UPDATED_AT = null;

    /**
     * Get the page.
     *
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['day' => 'date', 'created_at' => 'datetime'];
    }
}
