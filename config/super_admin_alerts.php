<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Kill switch
    |--------------------------------------------------------------------------
    |
    | Silences every Super Admin alert without touching a call site.
    |
    */

    'enabled' => (bool) env('SUPER_ADMIN_ALERTS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Recipients
    |--------------------------------------------------------------------------
    |
    | Fixed destinations read from the environment, never Super Admin models,
    | so alerting still works while the database is the problem. An alert goes
    | to every one that is set. With a secret, webhook calls carry an
    | X-Admin-Alert-Signature: sha256=... over the exact body.
    |
    */

    'recipients' => [
        'mail' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('SUPER_ADMIN_ALERT_EMAILS', '')),
        ))),
        'discord' => env('ADMIN_ALERT_DISCORD_WEBHOOK'),
        'webhook' => env('ADMIN_ALERT_WEBHOOK_URL'),
        'webhook_secret' => env('ADMIN_ALERT_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    |
    | Which events raise an alert.
    |
    */

    'events' => [
        'login_new_ip' => true,
        'locked_out' => true,
        'refresh_reuse_detected' => true,
        'ip_blocked' => true,
        'two_factor_reset' => true,
        'account_created' => true,
        'account_disabled' => true,
        'role_changed' => true,
        'spend_budget' => true,
        'spend_spike' => true,
        'model_price_drift' => true,
        'unit_economics' => true,
        'provider_paused' => true,
        'provider_byok_switched' => true,
        'channel_status_changed' => true,
        'provider_models_new' => true,
        'provider_model_missing' => true,
        'provider_sync_failed' => true,
        'provider_model_price_changed' => true,
        'provider_models_digest' => true,
        'audit_tampering' => true,
        'lockdown' => true,
        'workspace_usage_high' => true,
        'margin_floor' => true,
        'recommendations_new' => true,
    ],

    'usage_threshold_percent' => (int) env('ADMIN_ALERT_USAGE_THRESHOLD_PERCENT', 90),

    /*
    |--------------------------------------------------------------------------
    | Alert engine
    |--------------------------------------------------------------------------
    |
    | How `super-admin:alerts-evaluate` turns signals into alerts.
    |
    */

    'engine' => [
        // An unacknowledged alert is re-sent as critical after this long (0 turns escalation off).
        'escalate_after_minutes' => (int) env('SUPER_ADMIN_ALERT_ESCALATE_MINUTES', 60),
        // More notices than this in one evaluation are sent as a single digest.
        'digest_threshold' => 3,
        // Critical alerts ignore quiet hours.
        'quiet_hours' => [
            'enabled' => (bool) env('SUPER_ADMIN_ALERT_QUIET_HOURS', false),
            'start' => env('SUPER_ADMIN_ALERT_QUIET_START', '22:00'),
            'end' => env('SUPER_ADMIN_ALERT_QUIET_END', '07:00'),
            'timezone' => env('SUPER_ADMIN_ALERT_QUIET_TZ', 'UTC'),
        ],
        'keep_resolved_days' => 90,
    ],

];
