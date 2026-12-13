<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved copy of a page's draft: on each publish, when a member saves one, before a restore, and before an AI design is applied.
 *
 * @property int $number
 * @property array<string, mixed> $content
 * @property ?array<string, mixed> $variant_content
 * @property-read Page $page
 * @property-read ?User $creator
 */
#[Fillable(['page_id', 'number', 'kind', 'label', 'content', 'variant_content', 'created_by', 'created_at'])]
class PageVersion extends Model
{
    use HasUuids;

    public const string PUBLISHED = 'published';

    public const string SAVED = 'saved';

    public const string BEFORE_RESTORE = 'before_restore';

    public const string BEFORE_GENERATION = 'before_generation';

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
     * Get who saved it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'content' => 'array',
            'variant_content' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
