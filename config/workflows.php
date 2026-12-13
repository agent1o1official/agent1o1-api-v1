<?php

declare(strict_types=1);

return [

    'builder' => [
        'model_catalog' => env('WORKFLOW_BUILDER_MODEL_CATALOG', 'workflow-builder-assistant'),
        'archive_after_days' => (int) env('WORKFLOW_BUILDER_ARCHIVE_AFTER_DAYS', 30),
    ],

];
