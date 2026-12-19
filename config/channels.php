<?php

declare(strict_types=1);

return [

    'keep_messages_days' => (int) env('CHANNELS_KEEP_MESSAGES_DAYS', 90),

    'linked_destination' => env('CHANNELS_LINKED_DESTINATION', 'orb'),

    'auto_pause' => [
        'window_minutes' => 15,
        'min_messages' => 20,
        'failure_rate' => 0.5,
    ],

    'push' => [
        'fcm' => [
            'project_id' => env('CHANNELS_FCM_PROJECT_ID'),
            'service_account' => env('CHANNELS_FCM_SERVICE_ACCOUNT'),
        ],
        'apns' => [
            'team_id' => env('CHANNELS_APNS_TEAM_ID'),
            'key_id' => env('CHANNELS_APNS_KEY_ID'),
            'private_key' => env('CHANNELS_APNS_PRIVATE_KEY'),
            'bundle_id' => env('CHANNELS_APNS_BUNDLE_ID'),
            'production' => (bool) env('CHANNELS_APNS_PRODUCTION', false),
        ],
    ],

    'web' => [
        'daily_message_limit' => (int) env('CHAT_PAGE_DAILY_MESSAGES', 500),
        'messages_per_conversation' => 50,
        'max_message_chars' => 4000,
        'files_per_message' => 3,
        'files_per_conversation' => 10,
        'max_file_kilobytes' => 10240,
        'starts_per_address_per_day' => (int) env('CHAT_PAGE_STARTS_PER_ADDRESS', 30),
        'messages_per_address_per_day' => (int) env('CHAT_PAGE_MESSAGES_PER_ADDRESS', 150),
        'turnstile_secret' => env('CHAT_PAGE_TURNSTILE_SECRET'),
    ],

    'email' => [
        'inbound_domain' => env('CHANNELS_EMAIL_INBOUND_DOMAIN'),
        'inbound_token' => env('CHANNELS_EMAIL_INBOUND_TOKEN'),
        'require_proven_sender' => (bool) env('CHANNELS_EMAIL_REQUIRE_PROVEN_SENDER', true),
        'authserv_id' => env('CHANNELS_EMAIL_AUTHSERV_ID'),
        'platform_address' => env('CHANNELS_EMAIL_PLATFORM_ADDRESS'),
        'platform_aliases' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('CHANNELS_EMAIL_PLATFORM_ALIASES', ''))))),
        'platform_name' => env('CHANNELS_EMAIL_PLATFORM_NAME', env('ORB_NAME', 'Orb')),
        'platform_destination' => 'orb',
    ],

    'sms' => [
        'max_parts' => (int) env('CHANNELS_SMS_MAX_PARTS', 3),
        'orb_daily_messages' => (int) env('CHANNELS_SMS_ORB_DAILY_MESSAGES', 50),
        'platform' => [
            'account_sid' => env('TWILIO_ACCOUNT_SID'),
            'auth_token' => env('TWILIO_AUTH_TOKEN'),
            'phone_number' => env('TWILIO_PHONE_NUMBER'),
            'name' => env('CHANNELS_SMS_PLATFORM_NAME', env('ORB_NAME', 'Orb')),
            'signature' => env('CHANNELS_SMS_PLATFORM_SIGNATURE', '— '.env('ORB_NAME', 'Orb')),
            'destination' => 'orb',
            'per_minute' => (int) env('CHANNELS_SMS_PLATFORM_PER_MINUTE', 20),
            'per_hour' => (int) env('CHANNELS_SMS_PLATFORM_PER_HOUR', 200),
        ],
    ],

    'telegram' => [
        'description' => env('CHANNELS_TELEGRAM_DESCRIPTION', 'Send a message and get an answer here. Send /help to see what you can do, or /stop to stop a reply.'),
        'short_description' => env('CHANNELS_TELEGRAM_SHORT_DESCRIPTION', 'Answers your messages, powered by '.env('APP_NAME', 'Agent1o1').'.'),
    ],

    'teams' => [
        'app_id' => env('CHANNELS_TEAMS_APP_ID'),
        'app_password' => env('CHANNELS_TEAMS_APP_PASSWORD'),
        'token_tenant' => env('CHANNELS_TEAMS_TOKEN_TENANT', 'botframework.com'),
        'app_name' => env('CHANNELS_TEAMS_APP_NAME', env('APP_NAME', 'Agent1o1')),
        'accent_color' => env('CHANNELS_TEAMS_ACCENT_COLOR', '#4F46E5'),
    ],

    'discord' => [
        'application_id' => env('CHANNELS_DISCORD_APPLICATION_ID'),
        'public_key' => env('CHANNELS_DISCORD_PUBLIC_KEY'),
        'bot_token' => env('CHANNELS_DISCORD_BOT_TOKEN'),
        'client_secret' => env('CHANNELS_DISCORD_CLIENT_SECRET'),
        'permissions' => '274877975552',
    ],

    'slack' => [
        'client_id' => env('CHANNELS_SLACK_CLIENT_ID'),
        'client_secret' => env('CHANNELS_SLACK_CLIENT_SECRET'),
        'signing_secret' => env('CHANNELS_SLACK_SIGNING_SECRET'),
        'scopes' => 'commands,chat:write.public,app_mentions:read,channels:history,chat:write,groups:history,im:history,im:read,im:write,mpim:history,users:read,users:read.email,links:read,links:write,canvases:write,files:read,assistant:write',
        'canvas_min_chars' => (int) env('CHANNELS_SLACK_CANVAS_MIN_CHARS', 4000),
    ],

];
