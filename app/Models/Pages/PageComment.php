<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A comment in a page's builder: a thread about the page or one of its blocks, or a reply in one; a thread is resolved as a whole.
 *
 * @property ?CarbonImmutable $resolved_at
 * @property-read Page $page
 * @property-read ?User $author
 * @property-read ?User $resolver
 */
#[Fillable(['page_id', 'parent_id', 'block_id', 'user_id', 'body', 'resolved_at', 'resolved_by'])]
class PageComment extends Model
{
    use HasUuids;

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
     * Get who wrote it.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get who resolved the thread.
     *
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Get a thread's replies, oldest first.
     *
     * @return HasMany<PageComment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
