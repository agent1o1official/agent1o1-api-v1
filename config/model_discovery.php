<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Model Discovery
    |--------------------------------------------------------------------------
    |
    | Reads every provider's model list into a staging table so a super admin
    | can browse it and import models into the catalog. A sync never changes
    | the catalog: only an explicit import does, and what it creates starts
    | switched off.
    |
    */

    'enabled' => (bool) env('MODEL_DISCOVERY_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Schedule
    |--------------------------------------------------------------------------
    |
    | The daily sync runs before the price sync (03:40), so it sees the day's
    | list.
    |
    */

    'schedule_at' => env('MODEL_DISCOVERY_AT', '03:20'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout
    |--------------------------------------------------------------------------
    |
    | Seconds one request for a provider's model list may take.
    |
    */

    'http_timeout' => 20,

    /*
    |--------------------------------------------------------------------------
    | New Models
    |--------------------------------------------------------------------------
    |
    | How long a model counts as "new" after it is first seen.
    |
    */

    'new_window_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Missing Models
    |--------------------------------------------------------------------------
    |
    | How long a linked model may be missing from its provider's list before
    | it alerts.
    |
    */

    'missing_alert_after_days' => 2,

    /*
    |--------------------------------------------------------------------------
    | Upsert Chunk
    |--------------------------------------------------------------------------
    |
    | How many listed models are written to the staging table at a time.
    |
    */

    'upsert_chunk' => 200,

    /*
    |--------------------------------------------------------------------------
    | Max Pages
    |--------------------------------------------------------------------------
    |
    | The most pages followed for one provider's list.
    |
    */

    'max_pages' => 50,

    /*
    |--------------------------------------------------------------------------
    | Import
    |--------------------------------------------------------------------------
    |
    | The most models one import request may take. Up to `sync_threshold`
    | models are imported during the request; more are queued in jobs of
    | `chunk` models.
    |
    */

    'import' => [
        'max_per_request' => 1000,
        'sync_threshold' => 25,
        'chunk' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sources
    |--------------------------------------------------------------------------
    |
    | Which providers can be listed and how. `driver` picks the class that
    | reads the list: `openrouter`, `openai_compatible` (any OpenAI-style `GET
    | /models`), or a provider's own format (`anthropic`, `gemini`, `ollama`,
    | `bedrock`, `azure`). `key` defaults to the provider's key in
    | `config/ai.php`; `needs_key` false lists one without it, and `brand`
    | names the maker of every model a direct provider lists. The operator's
    | own endpoints are added automatically.
    |
    | Ollama is opt-in, as a local server is rarely reachable from production.
    | Bedrock needs AWS_BEARER_TOKEN_BEDROCK, and Azure models must still be
    | deployed before a route can use them.
    |
    */

    'sources' => [
        'openrouter' => ['driver' => 'openrouter', 'url' => 'https://openrouter.ai/api/v1/models', 'needs_key' => false],
        'openai' => ['driver' => 'openai_compatible', 'url' => 'https://api.openai.com/v1/models', 'brand' => 'openai'],
        'anthropic' => ['driver' => 'anthropic', 'url' => 'https://api.anthropic.com/v1/models', 'brand' => 'anthropic'],
        'gemini' => ['driver' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models', 'brand' => 'google'],
        'mistral' => ['driver' => 'openai_compatible', 'url' => 'https://api.mistral.ai/v1/models', 'brand' => 'mistral'],
        'deepseek' => ['driver' => 'openai_compatible', 'url' => 'https://api.deepseek.com/models', 'brand' => 'deepseek'],
        'xai' => ['driver' => 'openai_compatible', 'url' => 'https://api.x.ai/v1/models', 'brand' => 'xai'],
        'groq' => ['driver' => 'openai_compatible', 'url' => 'https://api.groq.com/openai/v1/models'],
        'fireworks' => ['driver' => 'openai_compatible', 'url' => 'https://api.fireworks.ai/inference/v1/models'],
        'together' => ['driver' => 'openai_compatible', 'url' => 'https://api.together.xyz/v1/models'],
        'ollama' => ['driver' => 'ollama', 'needs_key' => false, 'enabled' => (bool) env('MODEL_DISCOVERY_OLLAMA', false)],
        'bedrock' => ['driver' => 'bedrock'],
        'azure' => ['driver' => 'azure', 'brand' => 'openai'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Model Kinds
    |--------------------------------------------------------------------------
    |
    | Model ids matching these are not chat models, when the provider does not
    | say.
    |
    */

    'kind_patterns' => [
        'embedding' => ['/embed/i'],
        'image' => ['/dall-e|gpt-image|imagen|flux|stable-diffusion/i'],
        'audio' => ['/whisper|tts|transcribe|audio/i'],
        'moderation' => ['/moderation|guard/i'],
    ],

];
