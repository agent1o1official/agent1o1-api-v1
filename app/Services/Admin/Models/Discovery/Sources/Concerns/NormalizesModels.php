<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources\Concerns;

use App\Enums\Admin\ProviderModelKind;

/**
 * Turning a provider's own description of a model into the fields
 * `DiscoveredModel` keeps: the same rules for every source.
 */
trait NormalizesModels
{
    /**
     * Who makes the models this ids belong to, for providers that list many
     * makers' models without saying so.
     *
     * @var array<string, string>
     */
    private const array BRAND_PATTERNS = [
        '/claude/' => 'anthropic',
        '/^(gpt|o[1-9]|dall-e|whisper|text-embedding|chatgpt|tts|omni-moderation|codex)/' => 'openai',
        '/gemini|gemma|imagen|palm/' => 'google',
        '/llama/' => 'meta',
        '/mistral|mixtral|codestral|pixtral|ministral|magistral|devstral|voxtral/' => 'mistral',
        '/deepseek/' => 'deepseek',
        '/qwen|qwq/' => 'qwen',
        '/grok/' => 'xai',
        '/^phi-/' => 'microsoft',
        '/command|^aya/' => 'cohere',
        '/kimi|moonshot/' => 'moonshotai',
        '/glm/' => 'z-ai',
        '/nemotron/' => 'nvidia',
    ];

    /**
     * What a model is for. A provider's own word wins (its non-text output,
     * or `$hint`), then the id patterns; a model that outputs text (or does
     * not say) is a chat model.
     *
     * @param  list<string>|null  $inputModalities
     * @param  list<string>|null  $outputModalities
     */
    protected function classify(string $modelId, ?array $inputModalities, ?array $outputModalities, ?ProviderModelKind $hint = null): ProviderModelKind
    {
        if ($hint instanceof ProviderModelKind && $hint !== ProviderModelKind::Chat) {
            return $hint;
        }

        $outputs = array_map(strtolower(...), $outputModalities ?? []);

        if ($outputs !== [] && ! in_array('text', $outputs, true)) {
            return match (true) {
                in_array('embeddings', $outputs, true), in_array('embedding', $outputs, true) => ProviderModelKind::Embedding,
                in_array('image', $outputs, true) => ProviderModelKind::Image,
                in_array('audio', $outputs, true) => ProviderModelKind::Audio,
                default => ProviderModelKind::Other,
            };
        }

        foreach ((array) config('model_discovery.kind_patterns', []) as $kind => $patterns) {
            foreach ((array) $patterns as $pattern) {
                if (is_string($pattern) && preg_match($pattern, $modelId) === 1 && ($case = ProviderModelKind::tryFrom((string) $kind)) !== null) {
                    return $case;
                }
            }
        }

        return $outputs === [] || in_array('text', $outputs, true) ? ProviderModelKind::Chat : ProviderModelKind::Other;
    }

    protected function guessBrand(string $modelId): ?string
    {
        $id = strtolower($modelId);

        if (str_contains($id, '/')) {
            $id = substr($id, strrpos($id, '/') + 1);
        }

        foreach (self::BRAND_PATTERNS as $pattern => $brand) {
            if (preg_match($pattern, $id) === 1) {
                return $brand;
            }
        }

        return null;
    }

    /**
     * A positive whole number, or null.
     */
    protected function positiveInt(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * The provider's payload as kept on the row: a long description is cut.
     *
     * @param  array<mixed>  $raw
     *
     * @return array<string, mixed>
     */
    protected function trimRaw(array $raw): array
    {
        if (is_string($raw['description'] ?? null) && mb_strlen($raw['description']) > 2000) {
            $raw['description'] = mb_substr($raw['description'], 0, 2000);
        }

        $trimmed = [];

        foreach ($raw as $key => $value) {
            $trimmed[(string) $key] = $value;
        }

        return $trimmed;
    }

    /**
     * @return list<string>|null
     */
    protected function stringList(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $strings = array_values(array_unique(array_map(strtolower(...), array_filter($value, is_string(...)))));

        return $strings === [] ? null : $strings;
    }
}
