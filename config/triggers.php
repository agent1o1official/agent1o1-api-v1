<?php

declare(strict_types=1);

use App\Enums\Triggers\TriggerType;

return [

    /*
    |--------------------------------------------------------------------------
    | Circuit breaker
    |--------------------------------------------------------------------------
    |
    | A trigger switches itself off, and its owners are told, after this many
    | failed events in a row, or this many dropped without running. A trigger
    | may set its own failure limit within the range.
    |
    */

    'failures_before_disable' => (int) env('TRIGGERS_FAILURES_BEFORE_DISABLE', 3),

    'max_failures_range' => [1, 20],

    'skips_before_disable' => (int) env('TRIGGERS_SKIPS_BEFORE_DISABLE', 25),

    /*
    |--------------------------------------------------------------------------
    | Storm detector and holding events
    |--------------------------------------------------------------------------
    |
    | More events in a minute than the limit switch a trigger off. A trigger
    | that waits for quiet still runs once its oldest held event is this old.
    |
    */

    'storm' => [
        'enabled' => (bool) env('TRIGGERS_STORM_ENABLED', true),
        'max_events_per_minute' => (int) env('TRIGGERS_STORM_MAX_EVENTS_PER_MINUTE', 300),
    ],

    'debounce' => [
        'max_wait_seconds' => (int) env('TRIGGERS_DEBOUNCE_MAX_WAIT_SECONDS', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | POST /api/hooks/{token}: the token is the whole of the auth, so a leaked
    | or hammered URL stays cheap. Only the allowed headers are ever stored.
    |
    */

    'hook_rate_limit_per_minute' => (int) env('TRIGGERS_HOOK_RATE_LIMIT_PER_MINUTE', 120),

    'max_webhook_body_kb' => (int) env('TRIGGERS_MAX_WEBHOOK_BODY_KB', 1024),

    'payload_snippet_chars' => (int) env('TRIGGERS_PAYLOAD_SNIPPET_CHARS', 5000),

    'max_sync_wait_seconds' => (int) env('TRIGGERS_MAX_SYNC_WAIT_SECONDS', 25),

    'allowed_headers' => [
        'X-Notion-Signature',
        'X-GitHub-Delivery',
        'X-GitHub-Event',
        'X-Hub-Signature-256',
        'Stripe-Signature',
        'X-Slack-Signature',
        'X-Slack-Request-Timestamp',
        'Content-Type',
        'User-Agent',
    ],

    /*
    |--------------------------------------------------------------------------
    | Schedules and stuck events
    |--------------------------------------------------------------------------
    |
    | triggers:run-due fires each schedule whose next run has arrived. A slot
    | missed while the scheduler was down still fires once if it is recent
    | enough; older ones are skipped. Events left queued or running past
    | their grace period are put back on the queue by triggers:retry-stuck.
    |
    */

    'schedule_catch_up_minutes' => (int) env('TRIGGERS_SCHEDULE_CATCH_UP_MINUTES', 10),

    'stuck' => [
        'queued_after_minutes' => (int) env('TRIGGERS_STUCK_QUEUED_AFTER_MINUTES', 10),
        'running_after_minutes' => (int) env('TRIGGERS_STUCK_RUNNING_AFTER_MINUTES', 15),
        'batch_size' => (int) env('TRIGGERS_STUCK_BATCH_SIZE', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Polling
    |--------------------------------------------------------------------------
    |
    | Plain URLs and app readers switched on as triggers. No trigger polls more
    | often than the minimum or its plan allows; one poll looks at a capped
    | number of items. A "deleted" trigger keeps at most max_tracked ids to
    | notice what went missing; a longer list is refused. A quiet trigger waits one more interval for every few
    | empty polls, up to a multiple. A temporary error (a rate limit, a 5xx)
    | only counts toward the breaker after many in a row.
    |
    */

    'poll_every_minutes' => (int) env('TRIGGERS_POLL_EVERY_MINUTES', 15),

    'min_poll_interval_minutes' => (int) env('TRIGGERS_MIN_POLL_INTERVAL_MINUTES', 1),

    'poll_max_items' => (int) env('TRIGGERS_POLL_MAX_ITEMS', 100),

    'removal' => [
        'max_tracked' => (int) env('TRIGGERS_REMOVAL_MAX_TRACKED', 2000),
    ],

    'poll_lock_seconds' => (int) env('TRIGGERS_POLL_LOCK_SECONDS', 600),

    'poll_timeout_seconds' => (int) env('TRIGGERS_POLL_TIMEOUT_SECONDS', 55),

    'adaptive_poll' => [
        'enabled' => (bool) env('TRIGGERS_ADAPTIVE_POLL', true),
        'after_empty_polls' => (int) env('TRIGGERS_ADAPTIVE_POLL_AFTER', 6),
        'max_multiplier' => (int) env('TRIGGERS_ADAPTIVE_POLL_MAX', 4),
    ],

    'poll_transient_failures_before_count' => (int) env('TRIGGERS_POLL_TRANSIENT_FAILURES_BEFORE_COUNT', 30),

    /*
    |--------------------------------------------------------------------------
    | Instant delivery
    |--------------------------------------------------------------------------
    |
    | A polling trigger whose provider pushes its changes only polls this often,
    | to catch anything push missed. Pushed events are kept a few days.
    |
    */

    'push_reconcile_poll_minutes' => (int) env('TRIGGERS_PUSH_RECONCILE_POLL_MINUTES', 15),

    'provider_events_retention_days' => (int) env('TRIGGERS_PROVIDER_EVENTS_RETENTION_DAYS', 7),

    'push' => [
        'telegram' => ['enabled' => (bool) env('TRIGGERS_PUSH_TELEGRAM_ENABLED', true)],
        'discord' => ['enabled' => (bool) env('TRIGGERS_PUSH_DISCORD_ENABLED', true), 'max_age_seconds' => 300],
        'twilio' => ['enabled' => (bool) env('TRIGGERS_PUSH_TWILIO_ENABLED', true)],
        'typeform' => ['enabled' => (bool) env('TRIGGERS_PUSH_TYPEFORM_ENABLED', true)],
        'mailchimp' => ['enabled' => (bool) env('TRIGGERS_PUSH_MAILCHIMP_ENABLED', true)],
        'kit' => ['enabled' => (bool) env('TRIGGERS_PUSH_KIT_ENABLED', true)],
        'activecampaign' => ['enabled' => (bool) env('TRIGGERS_PUSH_ACTIVECAMPAIGN_ENABLED', true)],
        'resend' => ['enabled' => (bool) env('TRIGGERS_PUSH_RESEND_ENABLED', true)],
        'postmark' => ['enabled' => (bool) env('TRIGGERS_PUSH_POSTMARK_ENABLED', true)],
        'mailgun' => ['enabled' => (bool) env('TRIGGERS_PUSH_MAILGUN_ENABLED', true)],
        'stripe' => ['enabled' => (bool) env('TRIGGERS_PUSH_STRIPE_ENABLED', true)],
        'shopify' => ['enabled' => (bool) env('TRIGGERS_PUSH_SHOPIFY_ENABLED', true)],
        'trello' => ['enabled' => (bool) env('TRIGGERS_PUSH_TRELLO_ENABLED', true)],
        'asana' => ['enabled' => (bool) env('TRIGGERS_PUSH_ASANA_ENABLED', true)],
        'clickup' => ['enabled' => (bool) env('TRIGGERS_PUSH_CLICKUP_ENABLED', true)],
        'monday' => ['enabled' => (bool) env('TRIGGERS_PUSH_MONDAY_ENABLED', true)],
        'airtable' => ['enabled' => (bool) env('TRIGGERS_PUSH_AIRTABLE_ENABLED', true)],
        'pipedrive' => ['enabled' => (bool) env('TRIGGERS_PUSH_PIPEDRIVE_ENABLED', true)],
        'zoho' => ['enabled' => (bool) env('TRIGGERS_PUSH_ZOHO_ENABLED', true)],
        'zoho_desk' => ['enabled' => (bool) env('TRIGGERS_PUSH_ZOHO_DESK_ENABLED', true)],

        'slack' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_SLACK_ENABLED', false),
            'signing_secret' => env('TRIGGERS_SLACK_SIGNING_SECRET', env('SLACK_SIGNING_SECRET')),
            'max_age_seconds' => 300,
        ],

        'gmail' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_GMAIL_ENABLED', false),
            'topic' => env('TRIGGERS_GMAIL_PUBSUB_TOPIC'),
            'verification_token' => env('TRIGGERS_GMAIL_PUSH_TOKEN'),
        ],

        'outlook' => ['enabled' => (bool) env('TRIGGERS_PUSH_OUTLOOK_ENABLED', false)],
        'google_drive' => ['enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_DRIVE_ENABLED', false)],
        'google_calendar' => ['enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_CALENDAR_ENABLED', false)],
        'github' => ['enabled' => (bool) env('TRIGGERS_PUSH_GITHUB_ENABLED', false)],

        'google_sheets' => ['enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_SHEETS_ENABLED', false)],
        'google_docs' => ['enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_DOCS_ENABLED', false)],

        'google_forms' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_FORMS_ENABLED', false),
            'topic' => env('TRIGGERS_GOOGLE_FORMS_PUBSUB_TOPIC'),
            'verification_token' => env('TRIGGERS_GOOGLE_FORMS_PUSH_TOKEN'),
        ],

        'google_youtube' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_GOOGLE_YOUTUBE_ENABLED', false),
            'hub_url' => env('TRIGGERS_YOUTUBE_WEBSUB_HUB', 'https://pubsubhubbub.appspot.com/subscribe'),
            'lease_seconds' => 432000,
        ],

        'notion' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_NOTION_ENABLED', false),
            'verification_token' => env('TRIGGERS_NOTION_VERIFICATION_TOKEN'),
        ],

        'linear' => [
            'enabled' => (bool) env('TRIGGERS_PUSH_LINEAR_ENABLED', false),
            'max_age_seconds' => 300,
        ],
        'jira' => ['enabled' => (bool) env('TRIGGERS_PUSH_JIRA_ENABLED', false)],
    ],

    /*
    |--------------------------------------------------------------------------
    | Firing
    |--------------------------------------------------------------------------
    |
    | Each event starts its run in a queued job, retried with backoff. A
    | trigger or workspace over its concurrency cap waits and tries again.
    |
    */

    'fire_timeout_seconds' => (int) env('TRIGGERS_FIRE_TIMEOUT_SECONDS', 55),

    'fire_max_exceptions' => (int) env('TRIGGERS_FIRE_MAX_EXCEPTIONS', 5),

    'fire_backoff_seconds' => [10, 30, 90, 300, 900],

    'fire_lock' => [
        'release_after_seconds' => (int) env('TRIGGERS_FIRE_LOCK_RELEASE_AFTER_SECONDS', 30),
        'expire_after_seconds' => (int) env('TRIGGERS_FIRE_LOCK_EXPIRE_AFTER_SECONDS', 300),
    ],

    'max_concurrent_runs_per_workspace' => (int) env('TRIGGERS_MAX_CONCURRENT_RUNS_PER_WORKSPACE', 25),

    'concurrency_release_seconds' => (int) env('TRIGGERS_CONCURRENCY_RELEASE_SECONDS', 15),

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Events older than this are deleted; a polling trigger's are emptied
    | instead, since they mark what it has already seen.
    |
    */

    'events_retention_days' => (int) env('TRIGGERS_EVENTS_RETENTION_DAYS', 30),

    'prune_chunk' => (int) env('TRIGGERS_PRUNE_CHUNK', 1000),

    /*
    |--------------------------------------------------------------------------
    | Presets
    |--------------------------------------------------------------------------
    |
    | The trigger picker's catalogue: common schedules and provider webhooks
    | with their signature scheme and how a redelivery is recognised.
    |
    */

    'presets' => [
        ['category' => 'schedule', 'key' => 'schedule.daily', 'name' => 'Daily at 9am', 'type' => TriggerType::Schedule->value, 'config' => ['cron' => '0 9 * * *']],
        ['category' => 'schedule', 'key' => 'schedule.hourly', 'name' => 'Every hour', 'type' => TriggerType::Schedule->value, 'config' => ['cron' => '0 * * * *']],
        ['category' => 'github', 'key' => 'github.push', 'name' => 'GitHub: On Push', 'description' => 'Fires when a commit is pushed to a watched repository.', 'type' => TriggerType::Webhook->value, 'signature_scheme' => 'github', 'dedupe_header' => 'X-GitHub-Delivery'],
        ['category' => 'github', 'key' => 'github.pull_request', 'name' => 'GitHub: On Pull Request', 'description' => 'Fires when a pull request is opened, updated, or closed.', 'type' => TriggerType::Webhook->value, 'signature_scheme' => 'github', 'dedupe_header' => 'X-GitHub-Delivery'],
        ['category' => 'slack', 'key' => 'slack.event', 'name' => 'Slack: Event', 'description' => 'Fires on a subscribed Slack Events API event.', 'type' => TriggerType::Webhook->value, 'signature_scheme' => 'slack', 'dedupe_payload_path' => 'event_id'],
        ['category' => 'stripe', 'key' => 'stripe.event', 'name' => 'Stripe: Event', 'description' => 'Fires on a subscribed Stripe webhook event.', 'type' => TriggerType::Webhook->value, 'signature_scheme' => 'stripe', 'dedupe_payload_path' => 'id'],
    ],

];
