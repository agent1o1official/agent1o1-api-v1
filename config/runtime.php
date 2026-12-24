<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Steps per Turn
    |--------------------------------------------------------------------------
    |
    | The most model calls one turn may make; each tool round trip is one
    | step.
    |
    */

    'max_steps' => (int) env('RUNTIME_MAX_STEPS', 60),

    /*
    |--------------------------------------------------------------------------
    | Turn Timeout
    |--------------------------------------------------------------------------
    |
    | The longest a turn may run, in seconds.
    |
    */

    'turn_timeout' => (int) env('RUNTIME_TURN_TIMEOUT', 280),

    /*
    |--------------------------------------------------------------------------
    | Long Work
    |--------------------------------------------------------------------------
    |
    | Hosts that continue long work get this many seconds per stretch, and may
    | continue up to `max_continuations` times.
    |
    */

    'stretch_seconds' => (int) env('RUNTIME_STRETCH_SECONDS', 480),

    /*
    |--------------------------------------------------------------------------
    | Continuations
    |--------------------------------------------------------------------------
    |
    | How many times a turn doing long work may continue after its time is up.
    |
    */

    'max_continuations' => (int) env('RUNTIME_MAX_CONTINUATIONS', 8),

    /*
    |--------------------------------------------------------------------------
    | History
    |--------------------------------------------------------------------------
    |
    | The most recent messages replayed to the model on each turn.
    |
    */

    'history_messages' => (int) env('RUNTIME_HISTORY_MESSAGES', 40),

    /*
    |--------------------------------------------------------------------------
    | Stale Turns
    |--------------------------------------------------------------------------
    |
    | A running turn older than this no longer holds its session, and is
    | failed by `runtime:fail-stale-turns`.
    |
    */

    'turn_stale_after_minutes' => (int) env('RUNTIME_TURN_STALE_AFTER_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Stream Chunks
    |--------------------------------------------------------------------------
    |
    | How much streamed text, in bytes, is gathered before it is sent to the
    | live channel.
    |
    */

    'chunk_bytes' => 400,

    /*
    |--------------------------------------------------------------------------
    | Context Window
    |--------------------------------------------------------------------------
    |
    | How a turn's context is budgeted: the share of the window history may
    | use, when tools are shelved behind a search, and when older messages are
    | folded into a recap. `default_window_tokens` is used when the model
    | doesn't state its window.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Subagents
    |--------------------------------------------------------------------------
    |
    | How many subagent tasks may run at once, and how long a turn waits for
    | them.
    |
    */

    'subagents' => [
        'max_running' => 10,
        'wait_seconds' => 60,
        'poll_milliseconds' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Code Sandbox
    |--------------------------------------------------------------------------
    |
    | The cloud computer turns run code on (E2B). Without an E2B key it is
    | off. A conversation's computer is deleted after `idle_seconds` idle, and
    | `run_timeout_seconds` and `max_output_chars` bound one run.
    |
    | Code runs without approval, so it has no internet access but for the
    | `allowed_hosts`. List only hosts nobody could receive private data at.
    |
    */

    'sandbox' => [
        'driver' => env('RUNTIME_SANDBOX_DRIVER', env('E2B_API_KEY') ? 'e2b' : 'off'),
        'idle_seconds' => 900,
        'run_timeout_seconds' => 240,
        'max_output_chars' => 20000,
        'credits_per_minute' => 2,
        'allowed_hosts' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('RUNTIME_SANDBOX_ALLOWED_HOSTS', ''))))),
        'e2b' => [
            'api_key' => env('E2B_API_KEY'),
            'api_url' => env('E2B_API_URL', 'https://api.e2b.dev'),
            'domain' => env('E2B_DOMAIN', 'e2b.app'),
            'template' => env('E2B_TEMPLATE', 'code-interpreter-v1'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloud Browser
    |--------------------------------------------------------------------------
    |
    | The cloud browser provider turns can use; only "off" exists so far.
    |
    */

    'browser' => [
        'driver' => env('RUNTIME_BROWSER_DRIVER', 'off'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Member Devices
    |--------------------------------------------------------------------------
    |
    | How turns reach a member's own computer; only "off" exists so far.
    |
    */

    'devices' => [
        'driver' => env('RUNTIME_DEVICE_DRIVER', 'off'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Memory
    |--------------------------------------------------------------------------
    |
    | How many memories one session may keep, and how many are put in the
    | model's context before the rest are searched.
    |
    */

    'memory' => [
        'max_memories' => 200,
        'injected_memories' => 30,
    ],

];
