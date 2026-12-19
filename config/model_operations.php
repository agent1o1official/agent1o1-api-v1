<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Platform Spend Budget
    |--------------------------------------------------------------------------
    |
    | The spend guard reports the platform's daily provider spend against
    | `daily_usd`, warning at `warn_ratio` of it. With no budget set it says
    | nothing.
    |
    */

    'budget' => [
        'daily_usd' => is_numeric(env('MODEL_DAILY_BUDGET_USD')) ? (float) env('MODEL_DAILY_BUDGET_USD') : null,
        'warn_ratio' => (float) env('MODEL_BUDGET_WARN_RATIO', 0.8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspace Spend
    |--------------------------------------------------------------------------
    |
    | A workspace costing far more than usual (`spike_factor` times its usual
    | spend, once past `spike_min_usd`), or a paying workspace costing nearly
    | what it pays, is reported. A free or trial workspace that spikes is
    | paused until the end of the day while `auto_throttle` is on.
    |
    */

    'workspace' => [
        'daily_usd' => is_numeric(env('MODEL_WORKSPACE_DAILY_USD')) ? (float) env('MODEL_WORKSPACE_DAILY_USD') : null,
        'hourly_usd' => is_numeric(env('MODEL_WORKSPACE_HOURLY_USD')) ? (float) env('MODEL_WORKSPACE_HOURLY_USD') : null,
        'spike_factor' => (float) env('MODEL_WORKSPACE_SPIKE_FACTOR', 5),
        'spike_min_usd' => (float) env('MODEL_WORKSPACE_SPIKE_MIN_USD', 5),
        'auto_throttle' => (bool) env('MODEL_WORKSPACE_AUTO_THROTTLE', true),
        'margin_cost_ratio' => is_numeric(env('MODEL_WORKSPACE_MARGIN_RATIO')) ? (float) env('MODEL_WORKSPACE_MARGIN_RATIO') : 0.8,
        'margin_min_usd' => (float) env('MODEL_WORKSPACE_MARGIN_MIN_USD', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider Service Level Targets
    |--------------------------------------------------------------------------
    |
    | What a provider route should manage: the share of calls that succeed,
    | the share that fail over to another route, and the 95th percentile
    | latency. Routes with fewer than `min_calls` in the window are not
    | judged.
    |
    */

    'slo' => [
        'success_rate' => (float) env('MODEL_SLO_SUCCESS_RATE', 0.98),
        'failover_rate' => (float) env('MODEL_SLO_FAILOVER_RATE', 0.1),
        'p95_ms' => (int) env('MODEL_SLO_P95_MS', 30000),
        'min_calls' => (int) env('MODEL_SLO_MIN_CALLS', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Price Sync
    |--------------------------------------------------------------------------
    |
    | `models:sync-prices` reads a public list of model prices (OpenRouter's
    | by default) to fill in missing ones, and reports verified prices that
    | no longer match it.
    |
    */

    'price_sync' => [
        'enabled' => (bool) env('MODEL_PRICE_SYNC_ENABLED', true),
        'feed_url' => env('MODEL_PRICE_SYNC_FEED_URL', 'https://openrouter.ai/api/v1/models'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Abuse Risk List
    |--------------------------------------------------------------------------
    |
    | A workspace that pays nothing shows on the abuse list once its AI use in
    | the last week passes either mark.
    |
    */

    'abuse' => [
        'cost_usd' => (float) env('ABUSE_RISK_COST_USD', 5),
        'calls' => (int) env('ABUSE_RISK_CALLS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Analyst
    |--------------------------------------------------------------------------
    |
    | The model catalogue entry the admin analyst runs on. Its calls are the
    | platform's own, recorded under the admin_analyst feature.
    |
    */

    'analyst' => [
        'model' => env('ADMIN_ANALYST_MODEL', 'personal-assistant'),
    ],

];
