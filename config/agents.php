<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Model
    |--------------------------------------------------------------------------
    |
    | The model catalog entry agents use when neither the agent nor the
    | workspace has picked a model.
    |
    */

    'model_catalog' => env('AGENT_MODEL_CATALOG', 'personal-assistant'),

    /*
    |--------------------------------------------------------------------------
    | Public API Wait
    |--------------------------------------------------------------------------
    |
    | How long a public API message waits for the agent's reply before
    | answering 202, kept under PHP's usual time limit.
    |
    */

    'public_wait_seconds' => (int) env('AGENT_PUBLIC_WAIT_SECONDS', 25),

    /*
    |--------------------------------------------------------------------------
    | Stuck Work
    |--------------------------------------------------------------------------
    |
    | Minutes an eval case or a reflection review may run before it counts as
    | stuck.
    |
    */

    'stuck_after_minutes' => (int) env('AGENT_STUCK_AFTER_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Follow-Ups
    |--------------------------------------------------------------------------
    |
    | How far ahead an agent may set a follow-up, and how often a repeating
    | one may run at most.
    |
    */

    'follow_ups' => [
        'max_days_ahead' => (int) env('AGENT_FOLLOW_UPS_MAX_DAYS_AHEAD', 365),
        'min_interval_minutes' => (int) env('AGENT_FOLLOW_UPS_MIN_INTERVAL_MINUTES', 60),
    ],

];
