<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Weekly Briefing
    |--------------------------------------------------------------------------
    |
    | Who gets the Monday business briefing. Left empty, it goes to the super
    | admin alert mail recipients.
    |
    */

    'briefing' => [
        'recipients' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('INTELLIGENCE_BRIEFING_RECIPIENTS', ''))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recommendations
    |--------------------------------------------------------------------------
    |
    | When a suggestion is raised: an internal feature spending at least
    | `internal_feature_usd` a week on a premium model, a model reading under
    | `cache_hit_rate` of its input from the prompt cache, and how long one
    | click pauses an abusive workspace's AI use.
    |
    */

    'recommendations' => [
        'internal_feature_usd' => (float) env('INTELLIGENCE_INTERNAL_FEATURE_USD', 20),
        'cache_hit_rate' => (float) env('INTELLIGENCE_CACHE_HIT_RATE', 0.1),
        'abuse_pause_days' => (int) env('INTELLIGENCE_ABUSE_PAUSE_DAYS', 3),
    ],

];
