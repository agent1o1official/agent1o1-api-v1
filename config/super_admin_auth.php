<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Access Token Lifetime
    |--------------------------------------------------------------------------
    |
    | Access tokens are kept short, in minutes. A refresh rotates both the
    | access and the refresh token.
    |
    */

    'access_token_minutes' => (int) env('SUPER_ADMIN_ACCESS_TOKEN_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Refresh Token Lifetime
    |--------------------------------------------------------------------------
    |
    | How many days a refresh token can be used to get a new access token.
    |
    */

    'refresh_token_days' => (int) env('SUPER_ADMIN_REFRESH_TOKEN_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Absolute Session Lifetime
    |--------------------------------------------------------------------------
    |
    | A session can never outlive this many days, however often it is
    | refreshed.
    |
    */

    'session_absolute_days' => (int) env('SUPER_ADMIN_SESSION_ABSOLUTE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Setup Token Lifetime
    |--------------------------------------------------------------------------
    |
    | A setup token is what a super admin without confirmed two-factor
    | authentication receives: it only opens the setup endpoints.
    |
    */

    'setup_token_minutes' => 30,

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Challenge
    |--------------------------------------------------------------------------
    |
    | After the password step, a sign-in has this many minutes to enter its
    | two-factor code.
    |
    */

    'challenge_minutes' => 5,

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Attempts
    |--------------------------------------------------------------------------
    |
    | After this many wrong codes the challenge is dropped and the admin must
    | sign in again.
    |
    */

    'max_two_factor_attempts' => 5,

    /*
    |--------------------------------------------------------------------------
    | Login Lockout
    |--------------------------------------------------------------------------
    |
    | An account locks every "max_attempts" consecutive failures. "backoff"
    | lists the lock in minutes for the first, second, third (and so on)
    | lockout; the last entry repeats. A successful sign-in resets the count.
    |
    */

    'lockout' => [
        'max_attempts' => 5,
        'backoff' => [15, 30, 60, 240],
    ],

    /*
    |--------------------------------------------------------------------------
    | Passwords
    |--------------------------------------------------------------------------
    |
    | A password must be at least `min_length` characters. One older than
    | `rotation_days` (or never changed since the account was provisioned)
    | blocks everything except changing it, and `check_compromised` refuses
    | passwords found in known breaches.
    |
    */

    'password' => [
        'min_length' => 14,
        'rotation_days' => (int) env('SUPER_ADMIN_PASSWORD_ROTATION_DAYS', 90),
        'check_compromised' => (bool) env('SUPER_ADMIN_CHECK_COMPROMISED', env('APP_ENV') !== 'testing'),
    ],

];
