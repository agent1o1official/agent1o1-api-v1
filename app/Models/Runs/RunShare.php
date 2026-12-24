<?php

declare(strict_types=1);

namespace App\Models\Runs;

use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A public link to one run's result, opened by anyone who has it.
 *
 * The token is the only key. A revoked or expired link answers 404, like one that never existed.
 *
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?CarbonImmutable $last_viewed_at
 * @property-read Run $run
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'run_id', 'show_input', 'show_output', 'show_steps', 'show_branding', 'expires_at'])]
#[Hidden(['token'])]
class RunShare extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'show_input' => false,
        'show_output' => true,
        'show_steps' => true,
        'show_branding' => true,
        'view_count' => 0,
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the shared run.
     *
     * @return BelongsTo<Run, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /**
     * Get who made the link.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Determine whether the link opens. */
    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Get the link a visitor opens. */
    public function url(): string
    {
        return rtrim(config()->string('app.frontend_url'), '/').'/s/'.$this->token;
    }

    /**
     * Keep the links that open.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('revoked_at')->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'show_input' => 'boolean',
            'show_output' => 'boolean',
            'show_steps' => 'boolean',
            'show_branding' => 'boolean',
            'view_count' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_viewed_at' => 'datetime',
        ];
    }
}
