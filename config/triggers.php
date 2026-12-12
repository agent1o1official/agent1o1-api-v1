<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trigger Polling
    |--------------------------------------------------------------------------
    |
    | poll_max_items is how many items one poll hands over; the rest wait for
    | the next poll, so one huge response can't start thousands of runs.
    | removal.max_tracked is how many ids a "deleted" trigger may keep to
    | notice what went missing; a longer list is refused.
    |
    */

    'poll_max_items' => (int) env('TRIGGERS_POLL_MAX_ITEMS', 100),

    'removal' => [
        'max_tracked' => (int) env('TRIGGERS_REMOVAL_MAX_TRACKED', 2000),
    ],

];
