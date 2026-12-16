<?php

declare(strict_types=1);

return [

    'model_catalog' => env('AGENT_MODEL_CATALOG', 'personal-assistant'),

    // How long a public API message waits for the agent's reply before answering 202, kept under PHP's usual time limit.
    'public_wait_seconds' => (int) env('AGENT_PUBLIC_WAIT_SECONDS', 25),

];
