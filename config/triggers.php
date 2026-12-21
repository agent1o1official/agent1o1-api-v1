<?php

declare(strict_types=1);

use App\Enums\Triggers\TriggerType;

return [

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker
    |--------------------------------------------------------------------------
    |
    | A trigger switches itself off, and its owners are told, after this many
    | failed events in a row.
    |
    */

    'failures_before_disable' => (int) env('TRIGGERS_FAILURES_BEFORE_DISABLE', 3),

    /*
    |--------------------------------------------------------------------------
    | Failure Limit Range
    |--------------------------------------------------------------------------
    |
    | A trigger may set its own failure limit within this range.
    |
    */

    'max_failures_range' => [1, 20],

    /*
    |--------------------------------------------------------------------------
    | Skipped Events
    |--------------------------------------------------------------------------
    |
    | A trigger also switches itself off after this many events in a row are
    | dropped without running.
    |
    */

    'skips_before_disable' => (int) env('TRIGGERS_SKIPS_BEFORE_DISABLE', 25),

    /*
    |--------------------------------------------------------------------------
    | Storm Detector
    |--------------------------------------------------------------------------
    |
    | More events in a minute than `max_events_per_minute` switch a trigger
    | off, so a loop upstream can't start thousands of runs.
    |
    */

    'storm' => [
        'enabled' => (bool) env('TRIGGERS_STORM_ENABLED', true),
        'max_events_per_minute' => (int) env('TRIGGERS_STORM_MAX_EVENTS_PER_MINUTE', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Waiting for Quiet
    |--------------------------------------------------------------------------
    |
    | A trigger that waits for quiet still runs once its oldest held event is
    | `max_wait_seconds` old.
    |
    */

    'debounce' => [
        'max_wait_seconds' => (int) env('TRIGGERS_DEBOUNCE_MAX_WAIT_SECONDS', 3600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Rate Limit
    |--------------------------------------------------------------------------
    |
    | `POST /api/hooks/{token}` is authenticated by its token alone, so each
    | token may be called this many times per minute, keeping a leaked or
    | hammered URL cheap.
    |
    */

    'hook_rate_limit_per_minute' => (int) env('TRIGGERS_HOOK_RATE_LIMIT_PER_MINUTE', 120),

    /*
    |--------------------------------------------------------------------------
    | Webhook Body Size
    |--------------------------------------------------------------------------
    |
    | Webhook bodies larger than this many kilobytes are refused before
    | anything is parsed or stored.
    |
    */

    'max_webhook_body_kb' => (int) env('TRIGGERS_MAX_WEBHOOK_BODY_KB', 1024),

    /*
    |--------------------------------------------------------------------------
    | Payload Snippet
    |--------------------------------------------------------------------------
    |
    | How much of a webhook's raw body an event keeps for display.
    |
    */

    'payload_snippet_chars' => (int) env('TRIGGERS_PAYLOAD_SNIPPET_CHARS', 5000),

    /*
    |--------------------------------------------------------------------------
    | Synchronous Responses
    |--------------------------------------------------------------------------
    |
    | The longest a webhook that answers with its run's result may wait for
    | the run, in seconds.
    |
    */

    'max_sync_wait_seconds' => (int) env('TRIGGERS_MAX_SYNC_WAIT_SECONDS', 25),

    /*
    |--------------------------------------------------------------------------
    | Stored Headers
    |--------------------------------------------------------------------------
    |
    | The only webhook request headers ever stored on an event.
    |
    */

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
    | Schedules
    |--------------------------------------------------------------------------
    |
    | `triggers:run-due` fires each schedule whose next run has arrived. A
    | slot missed while the scheduler was down still fires once if it is no
    | older than this many minutes; older ones are skipped.
    |
    */

    'schedule_catch_up_minutes' => (int) env('TRIGGERS_SCHEDULE_CATCH_UP_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Stuck Events
    |--------------------------------------------------------------------------
    |
    | Events left queued or running past these grace periods are put back on
    | the queue by `triggers:retry-stuck`.
    |
    */

    'stuck' => [
        'queued_after_minutes' => (int) env('TRIGGERS_STUCK_QUEUED_AFTER_MINUTES', 10),
        'running_after_minutes' => (int) env('TRIGGERS_STUCK_RUNNING_AFTER_MINUTES', 15),
        'batch_size' => (int) env('TRIGGERS_STUCK_BATCH_SIZE', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | Polling Interval
    |--------------------------------------------------------------------------
    |
    | How often a plain URL or an app reader switched on as a trigger is
    | polled, unless it sets its own interval.
    |
    */

    'poll_every_minutes' => (int) env('TRIGGERS_POLL_EVERY_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Minimum Polling Interval
    |--------------------------------------------------------------------------
    |
    | No trigger polls more often than this, or than its plan allows.
    |
    */

    'min_poll_interval_minutes' => (int) env('TRIGGERS_MIN_POLL_INTERVAL_MINUTES', 1),

    /*
    |--------------------------------------------------------------------------
    | Items per Poll
    |--------------------------------------------------------------------------
    |
    | How many items one poll looks at; the rest wait for the next poll.
    |
    */

    'poll_max_items' => (int) env('TRIGGERS_POLL_MAX_ITEMS', 100),

    /*
    |--------------------------------------------------------------------------
    | Deleted-Item Triggers
    |--------------------------------------------------------------------------
    |
    | A "deleted" trigger keeps at most `max_tracked` ids to notice what went
    | missing; a longer list is refused.
    |
    */

    'removal' => [
        'max_tracked' => (int) env('TRIGGERS_REMOVAL_MAX_TRACKED', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Poll Lock
    |--------------------------------------------------------------------------
    |
    | How long a poll holds its trigger's lock if the worker dies mid-poll.
    |
    */

    'poll_lock_seconds' => (int) env('TRIGGERS_POLL_LOCK_SECONDS', 600),

    /*
    |--------------------------------------------------------------------------
    | Poll Timeout
    |--------------------------------------------------------------------------
    |
    | The longest one poll job may run, in seconds.
    |
    */

    'poll_timeout_seconds' => (int) env('TRIGGERS_POLL_TIMEOUT_SECONDS', 55),

    /*
    |--------------------------------------------------------------------------
    | Adaptive Polling
    |--------------------------------------------------------------------------
    |
    | A quiet trigger waits one more interval for every `after_empty_polls`
    | empty polls in a row, up to `max_multiplier` intervals.
    |
    */

    'adaptive_poll' => [
        'enabled' => (bool) env('TRIGGERS_ADAPTIVE_POLL', true),
        'after_empty_polls' => (int) env('TRIGGERS_ADAPTIVE_POLL_AFTER', 6),
        'max_multiplier' => (int) env('TRIGGERS_ADAPTIVE_POLL_MAX', 4),
    ],

    /*
    |--------------------------------------------------------------------------
    | Transient Poll Failures
    |--------------------------------------------------------------------------
    |
    | A temporary error (a rate limit, a 5xx) only counts toward the circuit
    | breaker after this many in a row.
    |
    */

    'poll_transient_failures_before_count' => (int) env('TRIGGERS_POLL_TRANSIENT_FAILURES_BEFORE_COUNT', 30),

    /*
    |--------------------------------------------------------------------------
    | Push Reconciliation
    |--------------------------------------------------------------------------
    |
    | A polling trigger whose provider pushes its changes only polls this
    | often, to catch anything push missed.
    |
    */

    'push_reconcile_poll_minutes' => (int) env('TRIGGERS_PUSH_RECONCILE_POLL_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Pushed Event Retention
    |--------------------------------------------------------------------------
    |
    | How many days events pushed by providers are kept.
    |
    */

    'provider_events_retention_days' => (int) env('TRIGGERS_PROVIDER_EVENTS_RETENTION_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Instant Delivery
    |--------------------------------------------------------------------------
    |
    | Per-provider switches for push delivery; off, a trigger polls instead.
    | Apps connected with the member's own bot or key are on by default. Slack
    | needs a signing secret, and Gmail and Google Forms a Pub/Sub topic and
    | verification token.
    |
    */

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
    | Fire Timeout
    |--------------------------------------------------------------------------
    |
    | Each event starts its run in a queued job, which may run this many
    | seconds.
    |
    */

    'fire_timeout_seconds' => (int) env('TRIGGERS_FIRE_TIMEOUT_SECONDS', 55),

    /*
    |--------------------------------------------------------------------------
    | Fire Retries
    |--------------------------------------------------------------------------
    |
    | How many exceptions a firing may throw before its event is marked
    | failed.
    |
    */

    'fire_max_exceptions' => (int) env('TRIGGERS_FIRE_MAX_EXCEPTIONS', 5),

    /*
    |--------------------------------------------------------------------------
    | Fire Backoff
    |--------------------------------------------------------------------------
    |
    | Seconds to wait before each retry of a failed firing.
    |
    */

    'fire_backoff_seconds' => [10, 30, 90, 300, 900],

    /*
    |--------------------------------------------------------------------------
    | Capacity Lock
    |--------------------------------------------------------------------------
    |
    | Limits are checked, the event claimed and its run started under one lock
    | per workspace. `wait_seconds` is how long a worker waits for it;
    | `expire_after_seconds` frees a lock whose worker died.
    |
    */

    'capacity_lock' => [
        'expire_after_seconds' => (int) env('TRIGGERS_CAPACITY_LOCK_EXPIRE_AFTER_SECONDS', 30),
        'wait_seconds' => (int) env('TRIGGERS_CAPACITY_LOCK_WAIT_SECONDS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fire Lock
    |--------------------------------------------------------------------------
    |
    | One firing per event at a time. `release_after_seconds` is how soon a
    | blocked copy retries; `expire_after_seconds` frees a lock whose worker
    | died.
    |
    */

    'fire_lock' => [
        'release_after_seconds' => (int) env('TRIGGERS_FIRE_LOCK_RELEASE_AFTER_SECONDS', 30),
        'expire_after_seconds' => (int) env('TRIGGERS_FIRE_LOCK_EXPIRE_AFTER_SECONDS', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Concurrent Runs
    |--------------------------------------------------------------------------
    |
    | Runs one workspace may have going at once through its triggers. A
    | trigger or workspace over its cap waits and tries again.
    |
    */

    'max_concurrent_runs_per_workspace' => (int) env('TRIGGERS_MAX_CONCURRENT_RUNS_PER_WORKSPACE', 25),

    /*
    |--------------------------------------------------------------------------
    | Concurrency Release
    |--------------------------------------------------------------------------
    |
    | How many seconds an event over the concurrency cap waits before it tries
    | again.
    |
    */

    'concurrency_release_seconds' => (int) env('TRIGGERS_CONCURRENCY_RELEASE_SECONDS', 15),

    /*
    |--------------------------------------------------------------------------
    | Event Retention
    |--------------------------------------------------------------------------
    |
    | Events older than this are deleted; a polling trigger's are emptied
    | instead, since they mark what it has already seen.
    |
    */

    'events_retention_days' => (int) env('TRIGGERS_EVENTS_RETENTION_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Prune Chunk
    |--------------------------------------------------------------------------
    |
    | How many event rows are deleted at a time.
    |
    */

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
