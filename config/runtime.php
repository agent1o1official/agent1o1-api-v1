<?php

declare(strict_types=1);

return [

    'max_steps' => (int) env('RUNTIME_MAX_STEPS', 60),

    'turn_timeout' => (int) env('RUNTIME_TURN_TIMEOUT', 280),

    'history_messages' => (int) env('RUNTIME_HISTORY_MESSAGES', 40),

    'turn_stale_after_minutes' => (int) env('RUNTIME_TURN_STALE_AFTER_MINUTES', 15),

    'chunk_bytes' => 400,

];
