<?php

declare(strict_types=1);

namespace App\Models\Workspaces;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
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
 * An emailed invitation to join a workspace with a role.
 *
 * @property Role $role
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $accepted_at
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'email', 'role', 'token_hash', 'invited_by', 'expires_at', 'accepted_at'])]
#[Hidden(['token_hash'])]
class WorkspaceInvitation extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'accepted_at' => null,
    ];

    /** Get the hash an invitation token is stored as. */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Get the workspace the invitation is for.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the member who sent it.
     *
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** Determine whether the invitation has run out. */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /** Determine whether someone has already accepted it. */
    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /**
     * Keep only invitations nobody has accepted yet.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('accepted_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }
}
