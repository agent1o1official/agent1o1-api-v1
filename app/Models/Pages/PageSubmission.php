<?php

declare(strict_types=1);

namespace App\Models\Pages;

use App\Models\Auth\User;
use App\Models\Runs\Run;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One use of a page: the run it started, who (a member, or a visitor kept only as a hash) and which version they saw; its result is read with a secret only they hold.
 *
 * @property bool $is_test
 * @property string $variant
 * @property ?array<string, mixed> $input
 * @property ?list<string> $output_keys
 * @property-read Page $page
 * @property-read ?Run $run
 * @property-read ?User $user
 */
#[Fillable(['workspace_id', 'page_id', 'run_id', 'user_id', 'visitor_hash', 'secret_hash', 'is_test', 'variant', 'input', 'output_keys'])]
#[Hidden(['secret_hash', 'visitor_hash'])]
class PageSubmission extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['is_test' => false, 'variant' => 'a'];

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
     * Get the run it started.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /**
     * Get the member who used it, when it was one.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Get how long its run took, once done. */
    public function durationSeconds(): ?int
    {
        return $this->run?->started_at !== null && $this->run->finished_at !== null ? (int) $this->run->started_at->diffInSeconds($this->run->finished_at) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'input' => 'array', 'output_keys' => 'array'];
    }
}
