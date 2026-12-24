<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A request for AI to design or rework a page's draft, and the content it proposed; nothing changes on the page until a member applies it.
 *
 * @property bool $keep_theme
 * @property string $status
 * @property ?array<string, mixed> $content
 * @property ?CarbonImmutable $applied_at
 * @property-read Page $page
 * @property-read ?User $user
 */
#[Fillable(['page_id', 'user_id', 'prompt', 'variant', 'keep_theme', 'status', 'content', 'error', 'applied_at'])]
class PageGeneration extends Model
{
    use HasUuids;

    public const string PENDING = 'pending';

    public const string RUNNING = 'running';

    public const string COMPLETED = 'completed';

    public const string FAILED = 'failed';

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'pending', 'variant' => 'a', 'keep_theme' => true];

    /** Determine whether it is done, one way or the other. */
    public function isFinished(): bool
    {
        return in_array($this->status, [self::COMPLETED, self::FAILED], true);
    }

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
     * Get who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['keep_theme' => 'boolean', 'content' => 'array', 'applied_at' => 'datetime'];
    }
}
