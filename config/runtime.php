<?php

declare(strict_types=1);

return [

    'max_steps' => (int) env('RUNTIME_MAX_STEPS', 60),

    'turn_timeout' => (int) env('RUNTIME_TURN_TIMEOUT', 280),

    'stretch_seconds' => (int) env('RUNTIME_STRETCH_SECONDS', 480),

    'max_continuations' => (int) env('RUNTIME_MAX_CONTINUATIONS', 8),

    'history_messages' => (int) env('RUNTIME_HISTORY_MESSAGES', 40),

    'turn_stale_after_minutes' => (int) env('RUNTIME_TURN_STALE_AFTER_MINUTES', 15),

    'chunk_bytes' => 400,

    'context' => [
        'default_window_tokens' => 128_000,
        'history_share' => 0.6,
        'chars_per_token' => 3,
        'shelve_tools_above' => (int) env('RUNTIME_SHELVE_TOOLS_ABOVE', 60),
        'tokens_per_tool' => 400,
        'output_tokens' => 8_192,
        'min_history_tokens' => 4_000,
        'replayed_result_chars' => 4_000,
        'compact_after_messages' => (int) env('RUNTIME_COMPACT_AFTER_MESSAGES', 60),
        'compact_at_ratio' => 0.5,
        'keep_recent_messages' => 20,
    ],

    'subagents' => [
        'max_running' => 10,
        'wait_seconds' => 60,
        'poll_milliseconds' => 1000,
    ],

    'sandbox' => [
        'driver' => env('RUNTIME_SANDBOX_DRIVER', env('E2B_API_KEY') ? 'e2b' : 'off'),
        'idle_seconds' => 900,
        'run_timeout_seconds' => 240,
        'max_output_chars' => 20000,
        'credits_per_minute' => 2,
        'e2b' => [
            'api_key' => env('E2B_API_KEY'),
            'api_url' => env('E2B_API_URL', 'https://api.e2b.dev'),
            'domain' => env('E2B_DOMAIN', 'e2b.app'),
            'template' => env('E2B_TEMPLATE', 'code-interpreter-v1'),
        ],
    ],

    'browser' => [
        'driver' => env('RUNTIME_BROWSER_DRIVER', 'off'),
    ],

    'devices' => [
        'driver' => env('RUNTIME_DEVICE_DRIVER', 'off'),
    ],

    'memory' => [
        'max_memories' => 200,
        'injected_memories' => 30,
    ],

];
