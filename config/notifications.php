<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | How many days read and unread inbox notifications, and delivery records,
    | are kept before they are pruned.
    |
    */

    'retention' => [
        'read_days' => (int) env('NOTIFICATIONS_READ_RETENTION_DAYS', 90),
        'unread_days' => (int) env('NOTIFICATIONS_UNREAD_RETENTION_DAYS', 180),
        'delivery_days' => (int) env('NOTIFICATIONS_DELIVERY_RETENTION_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspace Notification Channels
    |--------------------------------------------------------------------------
    |
    | Webhook, Slack and Discord channels a workspace sends notifications to.
    | A channel that fails `disable_after_failures` times in a row is switched
    | off. Webhooks are signed: the signature header carries "sha256=" and an
    | HMAC of "{timestamp}.{body}" with the channel's signing secret.
    |
    */

    'channels' => [
        'disable_after_failures' => (int) env('NOTIFICATIONS_DISABLE_CHANNEL_AFTER_FAILURES', 10),
        'signature_header' => 'X-Notification-Signature',
        'timestamp_header' => 'X-Notification-Timestamp',
        'payload_version' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily Summary
    |--------------------------------------------------------------------------
    |
    | Emails people chose to get as a summary are sent together once a day at
    | send_at, in UTC. Past max_items the summary only says how many more.
    |
    */

    'digest' => [
        'send_at' => env('NOTIFICATIONS_DIGEST_SEND_AT', '07:10'),
        'max_items' => 50,
    ],

];
