<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\SuperAdminAbility;
use App\Enums\Admin\SuperAdminRole;
use Carbon\CarbonImmutable;
use Database\Factories\Admin\SuperAdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Override;

/**
 * One person running the platform: not a User, with its own table, guard and tokens.
 *
 * The security columns (role, two-factor state, disabled, lockout) are kept
 * out of Fillable and only ever set by the Admin services.
 *
 * @property SuperAdminRole $role
 * @property ?string $two_factor_secret
 * @property ?list<string> $two_factor_recovery_codes
 * @property ?CarbonImmutable $two_factor_confirmed_at
 * @property ?list<string> $allowed_ips
 * @property ?CarbonImmutable $password_changed_at
 * @property int $failed_login_count
 * @property ?CarbonImmutable $locked_until
 * @property ?CarbonImmutable $last_login_at
 * @property ?CarbonImmutable $disabled_at
 * @property-read ?SuperAdmin $creator
 */
#[Fillable(['name', 'email', 'password', 'allowed_ips'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes'])]
class SuperAdmin extends Authenticatable
{
    /** @use HasFactory<SuperAdminFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['role' => 'viewer', 'failed_login_count' => 0];

    /** Determine whether two-factor sign-in is set up and confirmed. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Determine whether the account is switched off. */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /** Determine whether repeated failed sign-ins locked it for now. */
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Determine whether it is an owner. */
    public function isOwner(): bool
    {
        return $this->role === SuperAdminRole::Owner;
    }

    /** Determine whether its role allows an action. */
    public function hasAbility(SuperAdminAbility $ability): bool
    {
        return $this->role->allows($ability);
    }

    /** Determine whether its password must be changed first: never changed since it was made, or older than the rotation window. */
    public function passwordExpired(): bool
    {
        if ($this->password_changed_at === null) {
            return true;
        }

        $rotationDays = config()->integer('super_admin_auth.password.rotation_days');

        return $rotationDays > 0 && $this->password_changed_at->lt(now()->subDays($rotationDays));
    }

    /**
     * Get who made the account.
     *
     * @return BelongsTo<self, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by');
    }

    /**
     * Get its sessions.
     *
     * @return HasMany<SuperAdminToken, $this>
     */
    public function tokens(): HasMany
    {
        return $this->hasMany(SuperAdminToken::class);
    }

    /**
     * Get its sign-in history.
     *
     * @return HasMany<SuperAdminLoginEvent, $this>
     */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(SuperAdminLoginEvent::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => SuperAdminRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'allowed_ips' => 'array',
            'password_changed_at' => 'datetime',
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }
}
