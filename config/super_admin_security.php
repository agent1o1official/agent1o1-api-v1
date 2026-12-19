<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Network Allowlist
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs or CIDR ranges. Empty means no global restriction. A
    | non-empty list is enforced before authentication, so everyone else
    | (including the login endpoint) is refused. Each account can narrow this
    | further with its own `allowed_ips`.
    |
    */

    'allowed_ips' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('SUPER_ADMIN_ALLOWED_IPS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Operations Dashboards
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs or CIDR ranges allowed to open Horizon and Pulse
    | outside `local`. Empty means nobody. See `DashboardAccess`.
    |
    */

    'dashboard_ips' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('SUPER_ADMIN_DASHBOARD_IPS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | AI Endpoints
    |--------------------------------------------------------------------------
    |
    | Hosts (comma-separated, exact names or IPs) an operator endpoint may
    | point at even though they are private or plain http, such as a model
    | server on the internal network. Everything else must be https and
    | public. See `EndpointUrlGuard`.
    |
    */

    'endpoints' => [
        'private_hosts' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('SUPER_ADMIN_ENDPOINT_PRIVATE_HOSTS', '')),
        ))),
    ],

    /*
    |--------------------------------------------------------------------------
    | CORS
    |--------------------------------------------------------------------------
    |
    | Origins of the Super Admin frontend. `config/cors.php` reads the same
    | variable so the browser is allowed to call the API from these origins.
    |
    */

    'allowed_origins' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('SUPER_ADMIN_ALLOWED_ORIGINS', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Rate Limits
    |--------------------------------------------------------------------------
    |
    | Requests per minute. `auth` is keyed by IP and by the email being signed
    | in as, `api` by the authenticated super admin, and `sensitive` by the
    | super admin on the endpoints that need a reason and a fresh two-factor
    | code.
    |
    */

    'rate_limits' => [
        'auth' => 5,
        'api' => 120,
        'sensitive' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Step-Up Confirmation
    |--------------------------------------------------------------------------
    |
    | Sensitive writes need a written reason and a fresh authenticator code.
    |
    */

    'step_up' => [
        'reason_min_length' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | `credit_grant_max` caps what one request may add to (or take from) a
    | workspace's top-up credits. The broadcast limits cap a campaign's
    | recipients, emails per day and emails per second; 0 means no limit. A
    | campaign that sent nothing for `broadcast_stalled_after_minutes` lost
    | its worker and is picked up again.
    |
    */

    'limits' => [
        'credit_grant_max' => (int) env('SUPER_ADMIN_CREDIT_GRANT_MAX', 100000),
        'broadcast_max_recipients' => (int) env('SUPER_ADMIN_BROADCAST_MAX_RECIPIENTS', 50000),
        'broadcast_daily_limit' => (int) env('SUPER_ADMIN_BROADCAST_DAILY_LIMIT', 0),
        'broadcast_per_second' => (int) env('SUPER_ADMIN_BROADCAST_PER_SECOND', 0),
        'broadcast_stalled_after_minutes' => (int) env('SUPER_ADMIN_BROADCAST_STALLED_AFTER_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Idempotency
    |--------------------------------------------------------------------------
    |
    | How long, in hours, a repeated `Idempotency-Key` on a money-moving
    | request replays the first answer.
    |
    */

    'idempotency_ttl_hours' => 24,

];
