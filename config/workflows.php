<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Nesting Limit
    |--------------------------------------------------------------------------
    |
    | How deep workflows may call other workflows, so a workflow that calls
    | itself stops instead of nesting forever.
    |
    */

    'max_nesting' => (int) env('WORKFLOW_MAX_NESTING', 10),

    /*
    |--------------------------------------------------------------------------
    | Loop Limit
    |--------------------------------------------------------------------------
    |
    | The most items one loop step may run over.
    |
    */

    'max_loop_items' => (int) env('WORKFLOW_MAX_LOOP_ITEMS', 1000),

    /*
    |--------------------------------------------------------------------------
    | Lost Work
    |--------------------------------------------------------------------------
    |
    | A step still not done after this many minutes counts as lost with the
    | queue or a worker, and the run is moved on.
    |
    */

    'lost_after_minutes' => (int) env('WORKFLOW_LOST_AFTER_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Giving Up
    |--------------------------------------------------------------------------
    |
    | Lost work older than this many hours is not begun again, so a run that
    | stalled last week doesn't send its emails today.
    |
    */

    'give_up_after_hours' => (int) env('WORKFLOW_GIVE_UP_AFTER_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Workflow Builder
    |--------------------------------------------------------------------------
    |
    | The model catalog entry the AI workflow builder uses, and how many days
    | an idle builder session is kept before it is archived.
    |
    */

    'builder' => [
        'model_catalog' => env('WORKFLOW_BUILDER_MODEL_CATALOG', 'workflow-builder-assistant'),
        'archive_after_days' => (int) env('WORKFLOW_BUILDER_ARCHIVE_AFTER_DAYS', 30),
    ],

];
