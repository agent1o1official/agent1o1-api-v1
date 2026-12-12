<?php

declare(strict_types=1);

namespace App\Models\Auth;

use Database\Factories\Auth\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Override;

/**
 * A person who signs in to Agent1o1.
 *
 * @property ?list<string> $two_factor_recovery_codes
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'email_verified_at' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'pending_email' => null,
        'pending_email_requested_at' => null,
        'suspended_at' => null,
        'suspended_reason' => null,
    ];

    /** Store and match emails in one spelling. */
    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** Find the user signing in through Passport's password grant. */
    public function findForPassport(string $username): ?self
    {
        return self::query()->where('email', self::normalizeEmail($username))->first();
    }

    /**
     * Get the account's security log.
     *
     * @return HasMany<AuthEventLog, $this>
     */
    public function authEvents(): HasMany
    {
        return $this->hasMany(AuthEventLog::class);
    }

    /**
     * Get the Google and GitHub accounts the user signs in with.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** Determine whether a super admin has suspended the account. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Determine whether the user has confirmed two-factor authentication. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Get the private channel the user's broadcast notifications go to.
     *
     * The name is kept from agent1o1-api so existing clients keep listening.
     */
    public function receivesBroadcastNotificationsOn(): string
    {
        return 'App.Models.User.'.$this->id;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'pending_email_requested_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }
}
