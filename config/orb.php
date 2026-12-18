<?php

declare(strict_types=1);

return [

    'model_catalog' => env('ORB_MODEL_CATALOG', 'personal-assistant'),

    'name' => env('ORB_NAME', 'Orb'),

    'brand' => [
        'tagline' => env('ORB_TAGLINE', 'Your personal AI agent'),
        'description' => env('ORB_DESCRIPTION', 'Reads your apps, preps your day and handles your inbox.'),
        'emoji' => env('ORB_EMOJI', '🔮'),
        'color' => env('ORB_COLOR', '#7C3AED'),
        'icon_url' => env('ORB_ICON_URL', '/brand/assistant/icon.svg'),
    ],

    'quiet_reply' => 'NOTHING_TO_REPORT',

    'private_chat_hours' => (int) env('ORB_PRIVATE_CHAT_HOURS', 24),

    'decision_expires_minutes' => (int) env('ORB_DECISION_EXPIRES_MINUTES', 1440),

    'safety_check' => (bool) env('ORB_SAFETY_CHECK', true),

    'meeting_prep_minutes' => (int) env('ORB_MEETING_PREP_MINUTES', 30),
    'chat_pause_minutes' => (int) env('ORB_CHAT_PAUSE_MINUTES', 5),

    'max_announce_waits' => (int) env('ORB_MAX_ANNOUNCE_WAITS', 6),

];
