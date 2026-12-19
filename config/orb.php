<?php

declare(strict_types=1);

return [

    'model_catalog' => env('ORB_MODEL_CATALOG', 'personal-assistant'),

    'provider' => env('ORB_PROVIDER', ''),
    'model' => env('ORB_MODEL', ''),

    'name' => env('ORB_NAME', 'Orb'),

    'brand' => [
        'tagline' => env('ORB_TAGLINE', 'Your personal AI agent'),
        'description' => env('ORB_DESCRIPTION', 'Reads your apps, preps your day and handles your inbox.'),
        'emoji' => env('ORB_EMOJI', '🔮'),
        'color' => env('ORB_COLOR', '#7C3AED'),
        'icon_url' => env('ORB_ICON_URL', '/brand/assistant/icon.svg'),
        'avatar_url' => env('ORB_AVATAR_URL', '/brand/assistant/avatar.png'),
        'feature_names' => [
            'brief' => env('ORB_BRIEF_NAME', 'Daily brief'),
            'meeting_prep' => env('ORB_MEETING_PREP_NAME', 'Meeting prep'),
            'inbox' => env('ORB_INBOX_NAME', 'Smart inbox'),
            'follow_ups' => env('ORB_FOLLOW_UPS_NAME', 'Follow-ups'),
        ],
    ],

    'voice' => (bool) env('ORB_VOICE', true),

    'quiet_reply' => 'NOTHING_TO_REPORT',

    'private_chat_hours' => (int) env('ORB_PRIVATE_CHAT_HOURS', 24),

    'decision_expires_minutes' => (int) env('ORB_DECISION_EXPIRES_MINUTES', 1440),

    'safety_check' => (bool) env('ORB_SAFETY_CHECK', true),

    'meeting_prep_minutes' => (int) env('ORB_MEETING_PREP_MINUTES', 30),
    'chat_pause_minutes' => (int) env('ORB_CHAT_PAUSE_MINUTES', 5),

    'inbox' => [
        'min_confidence' => (float) env('ORB_INBOX_MIN_CONFIDENCE', 0.6),
        'labels_per_email' => (int) env('ORB_INBOX_LABELS_PER_EMAIL', 3),
    ],

    'follow_ups' => [
        'max_waiting' => (int) env('ORB_FOLLOW_UPS_MAX_WAITING', 50),
        'max_days' => (int) env('ORB_FOLLOW_UPS_MAX_DAYS', 90),
    ],

    'max_announce_waits' => (int) env('ORB_MAX_ANNOUNCE_WAITS', 6),

];
