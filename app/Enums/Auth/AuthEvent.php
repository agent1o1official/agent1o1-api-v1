<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** Something security-related that happened to an account, as kept in the auth event log. */
enum AuthEvent: string
{
    case Registered = 'registered';
    case LoggedIn = 'logged_in';
    case LoginFailed = 'login_failed';
    case AccountLocked = 'account_locked';
    case LoggedOut = 'logged_out';
    case LoggedOutAll = 'logged_out_all';
    case SessionRevoked = 'session_revoked';
    case PasswordChanged = 'password_changed';
    case PasswordResetRequested = 'password_reset_requested';
    case PasswordReset = 'password_reset';
    case EmailChangeRequested = 'email_change_requested';
    case EmailChanged = 'email_changed';
    case EmailVerified = 'email_verified';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TwoFactorChallengeFailed = 'two_factor_challenge_failed';
    case RecoveryCodesRegenerated = 'recovery_codes_regenerated';
    case SocialAccountLinked = 'social_account_linked';
    case AccountDeleted = 'account_deleted';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Account created',
            self::LoggedIn => 'Signed in',
            self::LoginFailed => 'Failed sign-in attempt',
            self::AccountLocked => 'Account temporarily locked',
            self::LoggedOut => 'Signed out',
            self::LoggedOutAll => 'Signed out of all devices',
            self::SessionRevoked => 'Session revoked',
            self::PasswordChanged => 'Password changed',
            self::PasswordResetRequested => 'Password reset requested',
            self::PasswordReset => 'Password reset',
            self::EmailChangeRequested => 'Email change requested',
            self::EmailChanged => 'Email address changed',
            self::EmailVerified => 'Email address verified',
            self::TwoFactorEnabled => 'Two-factor authentication enabled',
            self::TwoFactorDisabled => 'Two-factor authentication disabled',
            self::TwoFactorChallengeFailed => 'Failed two-factor code',
            self::RecoveryCodesRegenerated => 'Recovery codes regenerated',
            self::SocialAccountLinked => 'Social account linked',
            self::AccountDeleted => 'Account deleted',
        };
    }

    /**
     * Determine whether the account owner is emailed when this happens.
     *
     * EmailChanged is left out: by then the account has its new address, so that alert goes to the old one directly.
     */
    public function notifiesUser(): bool
    {
        return match ($this) {
            self::AccountLocked,
            self::EmailChangeRequested,
            self::PasswordChanged,
            self::PasswordReset,
            self::TwoFactorEnabled,
            self::TwoFactorDisabled,
            self::RecoveryCodesRegenerated,
            self::LoggedOutAll,
            self::SocialAccountLinked => true,
            default => false,
        };
    }

    /** Get what the owner should do if they did not do this themselves. */
    public function remediation(): string
    {
        return match ($this) {
            self::AccountLocked => 'If this was not you, someone is trying to guess your password. Change it once the lock lifts, and turn on two-factor authentication.',
            self::PasswordChanged, self::PasswordReset => 'If this was not you, reset your password immediately and sign out of every device.',
            self::EmailChangeRequested => 'If this was not you, change your password now: whoever requested this is trying to take the account over, and confirming the new address would let them reset your password.',
            self::EmailChanged => 'If this was not you, contact support straight away: whoever made this change can now request password resets.',
            self::TwoFactorDisabled => 'If this was not you, turn two-factor authentication back on and change your password.',
            self::TwoFactorEnabled, self::RecoveryCodesRegenerated => 'If this was not you, change your password and review your active sessions.',
            self::LoggedOutAll => 'If this was not you, change your password and review your active sessions.',
            self::SocialAccountLinked => 'If this was not you, unlink the provider and change your password.',
            default => 'If this was not you, change your password and review your active sessions.',
        };
    }
}
