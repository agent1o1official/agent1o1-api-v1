<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\Notifications\InboxNotification;
use App\Models\Workspaces\Workspace;
use App\Services\Auth\Timezones;
use Carbon\CarbonImmutable;
use Database\Factories\Auth\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
 * @property bool $has_password whether they chose a password, rather than only signing in through a provider
 * @property ?string $timezone their own timezone, instead of the workspace's
 * @property ?CarbonImmutable $marketing_opted_out_at when they asked for no marketing messages
 */
#[Fillable(['name', 'email', 'password', 'timezone'])]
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
        'current_workspace_id' => null,
        'free_workspace_id' => null,
        'timezone' => null,
        'marketing_opted_out_at' => null,
        'has_password' => true,
    ];

    /** Note that a password someone set is one they can be asked for, and drop an email change asked for under the old one. */
    #[Override]
    protected static function booted(): void
    {
        self::updating(function (User $user): void {
            if (! $user->isDirty('password')) {
                return;
            }

            if (! $user->isDirty('has_password')) {
                $user->has_password = true;
            }

            if (! $user->isDirty('pending_email')) {
                $user->pending_email = null;
                $user->pending_email_requested_at = null;
            }
        });
    }

    /** Get the timezone to show them times in: their own, else the workspace's. */
    public function timezoneIn(?Workspace $workspace): string
    {
        return $this->timezone ?? $workspace->timezone ?? Timezones::DEFAULT;
    }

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

    /** Get the stored path of the uploaded picture, if any; a user not read back since it was made has none loaded. */
    public function avatarPath(): ?string
    {
        $path = $this->getAttributes()['avatar_path'] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    /** Get the picture's link: the uploaded one, else the one from the Google or GitHub account. */
    public function avatarUrl(): ?string
    {
        $path = $this->avatarPath();

        if ($path !== null) {
            return route('internal.avatars.show', ['file' => basename($path)]);
        }

        $social = $this->socialAccounts()->whereNotNull('avatar')->value('avatar');

        return is_string($social) && $social !== '' ? $social : null;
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

    /**
     * Get the workspaces the user belongs to, with their role in each.
     *
     * @return BelongsToMany<Workspace, $this>
     */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_members')->withPivot('role')->withTimestamps();
    }

    /**
     * Get the workspace the user last worked in.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function currentWorkspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    /**
     * Get the user's inbox, newest first.
     *
     * @return MorphMany<InboxNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(InboxNotification::class, 'notifiable')->latest('occurred_at')->latest('id');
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
            'has_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'pending_email_requested_at' => 'datetime',
            'suspended_at' => 'datetime',
            'marketing_opted_out_at' => 'datetime',
            'onboarding_skipped_steps' => 'array',
            'onboarding_completed_at' => 'datetime',
            'onboarding_dismissed_at' => 'datetime',
            'onboarding_reminder_sent_at' => 'datetime',
        ];
    }
}
