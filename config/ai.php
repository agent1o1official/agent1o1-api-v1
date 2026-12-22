<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider Names
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the AI providers below should be the
    | default for AI operations when no explicit provider is provided
    | for the operation. This should be any provider defined below.
    |
    | `transcription_model` picks the transcription model; empty uses the
    | provider's default.
    |
    */

    'default' => 'openai',
    'default_for_images' => 'gemini',
    'default_for_audio' => 'openai',
    'default_for_transcription' => env('AI_TRANSCRIPTION_PROVIDER', 'openai'),
    'transcription_model' => env('AI_TRANSCRIPTION_MODEL', ''),
    'default_for_embeddings' => env('AI_EMBEDDINGS_PROVIDER', 'openai'),
    'default_for_reranking' => 'cohere',
    'default_for_classification' => 'typesafe',

    /*
    |--------------------------------------------------------------------------
    | Drivers That Take Images But Not Documents
    |--------------------------------------------------------------------------
    |
    | Their chat APIs refuse a whole call that carries a document, so the text
    | of each attached file is put in the message instead. Add a driver here
    | when a new provider behaves the same way.
    |
    */

    'image_only_drivers' => ['openai-compatible', 'deepseek', 'groq', 'ollama'],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Below you may configure caching strategies for AI related operations
    | such as embedding generation. You are free to adjust these values
    | based on your application's available caching stores and needs.
    |
    */

    'caching' => [
        'embeddings' => [
            'cache' => false,
            'store' => env('CACHE_STORE', 'database'),
            'individually' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Providers
    |--------------------------------------------------------------------------
    |
    | Below are each of your AI providers defined for this application. Each
    | represents an AI provider and API key combination which can be used
    | to perform tasks like text, image, and audio creation via agents.
    |
    | Gemini embeddings are stored at 768 dimensions instead of the default
    | 3,072, which keeps stored chunks a quarter of the size.
    |
    */

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'key' => env('ANTHROPIC_API_KEY'),
            'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
        ],

        'azure' => [
            'driver' => 'azure',
            'key' => env('AZURE_OPENAI_API_KEY'),
            'url' => env('AZURE_OPENAI_URL'),
            'api_version' => env('AZURE_OPENAI_API_VERSION', '2025-04-01-preview'),
            'deployment' => env('AZURE_OPENAI_DEPLOYMENT', 'gpt-6.2-sol'),
            'embedding_deployment' => env('AZURE_OPENAI_EMBEDDING_DEPLOYMENT', 'text-embedding-3-small'),
            'image_deployment' => env('AZURE_OPENAI_IMAGE_DEPLOYMENT', 'gpt-image-2.5-flare'),
            'store' => env('AZURE_OPENAI_STORE', true),
        ],

        'bedrock' => [
            'driver' => 'bedrock',
            'region' => env('AWS_BEDROCK_REGION', 'us-east-1'),
            'key' => env('AWS_BEARER_TOKEN_BEDROCK'),
            'access_key_id' => env('AWS_ACCESS_KEY_ID'),
            'secret_access_key' => env('AWS_SECRET_ACCESS_KEY'),
            'session_token' => env('AWS_SESSION_TOKEN'),
            'use_default_credential_provider' => env('AWS_USE_DEFAULT_CREDENTIALS', true),
            'assume_role' => [
                'arn' => env('AWS_BEDROCK_ASSUME_ROLE_ARN'),
                'session_name' => env('AWS_BEDROCK_ASSUME_ROLE_SESSION_NAME'),
                'duration_seconds' => env('AWS_BEDROCK_ASSUME_ROLE_DURATION_SECONDS'),
                'external_id' => env('AWS_BEDROCK_ASSUME_ROLE_EXTERNAL_ID'),
            ],
        ],

        'cohere' => [
            'driver' => 'cohere',
            'key' => env('COHERE_API_KEY'),
        ],

        'deepseek' => [
            'driver' => 'deepseek',
            'key' => env('DEEPSEEK_API_KEY'),
        ],

        'eleven' => [
            'driver' => 'eleven',
            'key' => env('ELEVENLABS_API_KEY'),
        ],

        'fireworks' => [
            'driver' => 'openai-compatible',
            'key' => env('FIREWORKS_API_KEY'),
            'url' => env('FIREWORKS_URL') ?: 'https://api.fireworks.ai/inference/v1',
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
            'models' => [
                'embeddings' => ['dimensions' => (int) env('GEMINI_EMBEDDINGS_DIMENSIONS', 768)],
            ],
        ],

        'groq' => [
            'driver' => 'groq',
            'key' => env('GROQ_API_KEY'),
        ],

        'huggingface' => [
            'driver' => 'openai-compatible',
            'key' => env('HUGGINGFACE_API_KEY'),
            'url' => env('HUGGINGFACE_URL') ?: 'https://router.huggingface.co/v1',
        ],

        'jina' => [
            'driver' => 'jina',
            'key' => env('JINA_API_KEY'),
        ],

        'laravel-cloud' => [
            'driver' => 'laravel-cloud',
            'key' => env('LARAVEL_CLOUD_MODEL_GATEWAY_API_KEY'),
            'url' => env('LARAVEL_CLOUD_MODEL_GATEWAY_URL', 'https://gateway.laravel.cloud'),
        ],

        'mistral' => [
            'driver' => 'mistral',
            'key' => env('MISTRAL_API_KEY'),
        ],

        'ollama' => [
            'driver' => 'ollama',
            'key' => env('OLLAMA_API_KEY', ''),
            'url' => env('OLLAMA_URL', 'http://localhost:11434'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
            'store' => env('OPENAI_STORE', true),
        ],

        'openai-compatible' => [
            'driver' => 'openai-compatible',
            'url' => env('OPENAI_COMPATIBLE_URL'),
            'key' => env('OPENAI_COMPATIBLE_API_KEY'),
        ],

        'open-responses' => [
            'driver' => 'open-responses',
            'url' => env('OPEN_RESPONSES_URL'),
            'key' => env('OPEN_RESPONSES_API_KEY'),
        ],

        'openrouter' => [
            'driver' => 'openrouter',
            'key' => env('OPENROUTER_API_KEY'),
        ],

        'together' => [
            'driver' => 'openai-compatible',
            'key' => env('TOGETHER_API_KEY'),
            'url' => env('TOGETHER_URL') ?: 'https://api.together.xyz/v1',
        ],

        'typesafe' => [
            'driver' => 'typesafe',
            'key' => env('TYPESAFE_API_KEY'),
        ],

        'verboo' => [
            'driver' => 'openai-compatible',
            'key' => env('VERBOO_API_KEY'),
            'url' => env('VERBOO_URL') ?: 'https://code.verboo.ai/router/v1',
        ],

        'voyageai' => [
            'driver' => 'voyageai',
            'key' => env('VOYAGEAI_API_KEY'),
        ],

        'vyce' => [
            'driver' => 'openai-compatible',
            'key' => env('VYCE_API_KEY'),
            'url' => env('VYCE_URL') ?: 'https://vyceai.com/v1',
        ],

        'xai' => [
            'driver' => 'xai',
            'key' => env('XAI_API_KEY'),
        ],

        'xkiro' => [
            'driver' => 'openai-compatible',
            'key' => env('XKIRO_API_KEY'),
            'url' => env('XKIRO_URL') ?: 'https://api.xkiro.com/v1',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | How a model call becomes credits. A call is billed at its real dollar
    | cost from the model_prices table (`credit_value_usd` in billing.php),
    | plus compute time and a fee for running it. A call on the workspace's
    | own key pays no model cost, only compute and its own fee rate.
    |
    | `price_enforcement` decides what a call on the platform's key does when
    | its price isn't verified: "off", "warn" (runs and is counted) or
    | "enforce" (refused). A model with no price is billed at the dearest
    | price of its cost tier, or `unpriced_fallback` per million tokens, so a
    | missing price overcharges instead of losing money. Cached tokens without
    | their own price are billed at the input price times
    | `cache_price_fallback`.
    |
    */

    'pricing' => [
        'orchestration_fee_rate' => (float) env('AI_ORCHESTRATION_FEE_RATE', 0.08),
        'own_key_fee_rate' => (float) env('AI_OWN_KEY_FEE_RATE', 0.16),
        'compute_credits_per_minute' => (int) env('AI_COMPUTE_CREDITS_PER_MINUTE', 5),
        'credits_per_tool_call' => (int) env('AI_CREDITS_PER_TOOL_CALL', 1),
        'price_enforcement' => env('AI_PRICE_ENFORCEMENT', 'warn'),
        'unpriced_fallback' => [
            'mode' => env('AI_UNPRICED_MODE', 'tier_max'),
            'input' => (float) env('AI_UNPRICED_INPUT_PER_MTOK', 15.0),
            'output' => (float) env('AI_UNPRICED_OUTPUT_PER_MTOK', 75.0),
        ],

        'cache_price_fallback' => [
            'read' => (float) env('AI_CACHE_READ_MULTIPLIER', 1.0),
            'write' => (float) env('AI_CACHE_WRITE_MULTIPLIER', 1.0),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Call Log
    |--------------------------------------------------------------------------
    |
    | Every AI call is logged with its tokens and its cost to the platform,
    | for billing, spend limits and reports. Calls older than retention_days
    | are pruned, and never sooner than seven days. Each hour the latest
    | rollup_days are summed into daily usage per workspace and model.
    |
    */

    'calls' => [
        'retention_days' => (int) env('AI_CALLS_RETENTION_DAYS', 180),
        'rollup_days' => (int) env('AI_USAGE_ROLLUP_DAYS', 2),
    ],

];
