<?php

declare(strict_types=1);

return [

    'max_nesting' => (int) env('WORKFLOW_MAX_NESTING', 10),

    'max_loop_items' => (int) env('WORKFLOW_MAX_LOOP_ITEMS', 1000),

    'lost_after_minutes' => (int) env('WORKFLOW_LOST_AFTER_MINUTES', 15),

    'give_up_after_hours' => (int) env('WORKFLOW_GIVE_UP_AFTER_HOURS', 24),

    'builder' => [
        'model_catalog' => env('WORKFLOW_BUILDER_MODEL_CATALOG', 'workflow-builder-assistant'),
        'archive_after_days' => (int) env('WORKFLOW_BUILDER_ARCHIVE_AFTER_DAYS', 30),
    ],

];
