<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Model discovery
|--------------------------------------------------------------------------
|
| Reads every provider's model list into a staging table (`provider_models`)
| so a super admin can browse it and import models into the catalog. A sync
| never changes the catalog: only an explicit import does, and what it
| creates starts switched off. See `App\Services\Ai\Discovery`.
|
| `sources` says which providers can be listed and how. `driver` picks the
| class that reads the list:
|  - `openrouter`: OpenRouter's public list, with prices and capabilities;
|  - `openai_compatible`: any OpenAI-style `GET /models`;
|  - `anthropic`, `gemini`, `ollama`, `bedrock`, `azure`: those providers'
|    own list formats.
| `key` defaults to `config("ai.providers.{provider}.key")`; `needs_key`
| false lists a provider without one. `brand` names the maker of every model
| a direct provider lists. `enabled` false leaves a source out. The
| operator's own endpoints (`ai_endpoints`) are added automatically.
|
*/

return [

    'enabled' => (bool) env('MODEL_DISCOVERY_ENABLED', true),

    // Before `model-prices:sync` (03:40), so it sees the day's list.
    'schedule_at' => env('MODEL_DISCOVERY_AT', '03:20'),

    'http_timeout' => 20,

    // How long a model counts as "new" after it is first seen.
    'new_window_days' => 7,

    // How long a linked model may be missing from its provider's list before it alerts.
    'missing_alert_after_days' => 2,

    'upsert_chunk' => 200,

    // The most pages followed for one provider's list.
    'max_pages' => 50,

    'import' => [
        'max_per_request' => 1000,
        // This many models or fewer are imported during the request; more are queued.
        'sync_threshold' => 25,
        // Models per queued job.
        'chunk' => 50,
    ],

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
        // A local Ollama is rarely reachable from production, so it is opt-in. Its URL is `ai.providers.ollama.url`.
        'ollama' => ['driver' => 'ollama', 'needs_key' => false, 'enabled' => (bool) env('MODEL_DISCOVERY_OLLAMA', false)],
        // Needs a Bedrock API key (AWS_BEARER_TOKEN_BEDROCK); the region is ai.providers.bedrock.region.
        'bedrock' => ['driver' => 'bedrock'],
        // The resource is ai.providers.azure.url; models must still be deployed there before a route can use them.
        'azure' => ['driver' => 'azure', 'brand' => 'openai'],
    ],

    // Model ids matching these are not chat models (when the provider does not say).
    'kind_patterns' => [
        'embedding' => ['/embed/i'],
        'image' => ['/dall-e|gpt-image|imagen|flux|stable-diffusion/i'],
        'audio' => ['/whisper|tts|transcribe|audio/i'],
        'moderation' => ['/moderation|guard/i'],
    ],

];
