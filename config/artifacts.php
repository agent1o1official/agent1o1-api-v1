<?php

declare(strict_types=1);

return [

    'disk' => env('ARTIFACTS_DISK', 'local'),

    'max_upload_kilobytes' => (int) env('ARTIFACTS_MAX_UPLOAD_KILOBYTES', 25600),

    'preview_minutes' => 10,

];
