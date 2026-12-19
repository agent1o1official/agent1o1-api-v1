<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One super admin session: an access and refresh token pair, kept only as hashes, rotated within one family.
 *
 * @property string $family_id
 * @property string $scope
 * @property CarbonImmutable $access_expires_at
 * @property ?CarbonImmutable $refresh_expires_at
 * @property CarbonImmutable $absolute_expires_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?CarbonImmutable $last_used_at
 * @property-read ?SuperAdmin $admin
 */
#[Fillable(['super_admin_id', 'family_id', 'scope', 'access_token_hash', 'refresh_token_hash', 'access_expires_at', 'refresh_expires_at', 'absolute_expires_at', 'revoked_at', 'ip_address', 'user_agent', 'last_used_at'])]
#[Hidden(['access_token_hash', 'refresh_token_hash'])]
class SuperAdminToken extends Model
{
    use HasUuids;

    /** Full access: issued only after the two-factor challenge. */
    public const string SCOPE_FULL = 'full';

    /** Opens only the password change and two-factor setup. */
    public const string SCOPE_SETUP = 'setup';

    /** Determine whether it gives full access. */
    public function isFull(): bool
    {
        return $this->scope === self::SCOPE_FULL;
    }

    /** Determine whether it was revoked. */
    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** Determine whether its access token has run out. */
    public function accessExpired(): bool
    {
        return $this->access_expires_at->isPast() || $this->absolute_expires_at->isPast();
    }

    /** Determine whether it can no longer be refreshed. */
    public function refreshExpired(): bool
    {
        return $this->refresh_expires_at === null || $this->refresh_expires_at->isPast() || $this->absolute_expires_at->isPast();
    }

    /**
     * Get the super admin.
     *
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class, 'super_admin_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_expires_at' => 'datetime',
            'refresh_expires_at' => 'datetime',
            'absolute_expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }
}
