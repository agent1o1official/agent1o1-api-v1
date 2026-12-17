<?php

declare(strict_types=1);

/*
| Starting list prices in US dollars per million tokens, by provider:model.
| Best effort and unverified until checked against each vendor; a price
| already in the table is never changed.
*/

return [
    'openai:gpt-4o' => ['input' => 2.50, 'output' => 10.00],
    'openai:gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
    'openai:text-embedding-3-small' => ['input' => 0.02, 'output' => 0.00],
    'openai:text-embedding-3-large' => ['input' => 0.13, 'output' => 0.00],
    'gemini:gemini-embedding-2' => ['input' => 0.15, 'output' => 0.00],
    'anthropic:claude-haiku-4-5-20251001' => ['input' => 1.00, 'output' => 5.00],
    'fireworks:accounts/fireworks/models/llama-v3p1-405b-instruct' => ['input' => 3.00, 'output' => 3.00],

];
