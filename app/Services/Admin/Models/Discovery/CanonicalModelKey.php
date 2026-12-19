<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

/**
 * The provider-neutral name of a model, so the same model can be found
 * across providers: `anthropic/claude-haiku-4.5` (OpenRouter) and
 * `claude-haiku-4-5-20251001` (Anthropic) are both `claude-haiku-4-5`.
 */
final class CanonicalModelKey
{
    public static function from(string $modelId): string
    {
        $key = strtolower(trim($modelId));

        // `vendor/model`, `accounts/fireworks/models/model`, `models/gemini-...`
        if (str_contains($key, '/')) {
            $key = substr($key, strrpos($key, '/') + 1);
        }

        // `:free`, `:beta`, `:latest` (Ollama tags), `@20251001` (Vertex-style versions)
        $key = (string) preg_replace('/[:@].*$/', '', $key);

        $key = (string) preg_replace('/-(\d{8}|\d{4}-\d{2}-\d{2})$/', '', $key);
        $key = (string) preg_replace('/-latest$/', '', $key);
        $key = (string) preg_replace('/-(\d{8}|\d{4}-\d{2}-\d{2})$/', '', $key);

        $key = str_replace(['.', '_', ' '], '-', $key);
        $key = (string) preg_replace('/-+/', '-', $key);

        return trim($key, '-');
    }

    /**
     * A catalog slug made from a key: what `StoreModelRequest` accepts.
     */
    public static function slug(string $key, string $prefix = ''): string
    {
        $slug = strtolower($prefix.$key);
        $slug = (string) preg_replace('/[^a-z0-9.-]+/', '-', $slug);
        $slug = (string) preg_replace('/([.-])[.-]+/', '$1', $slug);

        return trim(substr(trim($slug, '.-'), 0, 72), '.-');
    }
}
