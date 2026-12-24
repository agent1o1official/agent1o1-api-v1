<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Enums\Admin\ProviderModelKind;
use App\Services\Admin\Models\Discovery\DiscoveredModel;

/**
 * Any OpenAI-style `GET /models` (`{"data": [{"id": ...}]}`). Most lists
 * carry only ids; the optional fields some providers add are read when
 * present: Groq's `context_window`, Together's `context_length`,
 * `display_name`, `type` and per-million `pricing`, Mistral's
 * `max_context_length` and `capabilities`, Fireworks' `supports_*` flags.
 */
class OpenAiCompatibleSource extends ConfiguredSource
{
    public function fetch(): array
    {
        return $this->parse($this->request('bearer', $this->key())->get((string) $this->url())->throw()->json());
    }

    /**
     * @return list<DiscoveredModel>
     */
    protected function parse(mixed $body): array
    {
        // Together answers with a bare array rather than `{"data": [...]}`.
        $models = is_array($body) && array_is_list($body) ? $body : (is_array($body) ? (array) ($body['data'] ?? []) : []);
        $found = [];

        foreach ($models as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null) || $model['id'] === '') {
                continue;
            }

            $id = $model['id'];
            $capabilities = $this->capabilities($model);

            $found[] = new DiscoveredModel(
                provider: $this->provider,
                modelId: $id,
                displayName: $this->displayName($model),
                brand: $this->fixedBrand() ?? $this->guessBrand($id),
                kind: $this->classify($id, null, null, $this->kindHint($model)),
                contextWindow: $this->positiveInt($model['context_window'] ?? $model['context_length'] ?? $model['max_context_length'] ?? null),
                maxOutputTokens: $this->positiveInt($model['max_completion_tokens'] ?? $model['max_output_tokens'] ?? null),
                capabilities: $capabilities,
                pricing: $this->pricing($model),
                raw: $this->trimRaw($model),
            );
        }

        return $found;
    }

    /**
     * @param  array<mixed>  $model
     */
    private function displayName(array $model): ?string
    {
        foreach (['display_name', 'name'] as $field) {
            if (is_string($model[$field] ?? null) && $model[$field] !== '' && $model[$field] !== $model['id']) {
                return $model[$field];
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $model
     *
     * @return array{tool_use?: bool, vision?: bool}|null
     */
    private function capabilities(array $model): ?array
    {
        $capabilities = [];

        if (is_array($model['capabilities'] ?? null)) {
            if (is_bool($model['capabilities']['function_calling'] ?? null)) {
                $capabilities['tool_use'] = $model['capabilities']['function_calling'];
            }

            if (is_bool($model['capabilities']['vision'] ?? null)) {
                $capabilities['vision'] = $model['capabilities']['vision'];
            }
        }

        if (is_bool($model['supports_tools'] ?? null)) {
            $capabilities['tool_use'] = $model['supports_tools'];
        }

        if (is_bool($model['supports_image_input'] ?? null)) {
            $capabilities['vision'] = $model['supports_image_input'];
        }

        return $capabilities === [] ? null : $capabilities;
    }

    /**
     * Together's own word on what a model is for.
     *
     * @param  array<mixed>  $model
     */
    private function kindHint(array $model): ?ProviderModelKind
    {
        return match (is_string($model['type'] ?? null) ? strtolower($model['type']) : null) {
            'embedding' => ProviderModelKind::Embedding,
            'image' => ProviderModelKind::Image,
            'audio', 'transcribe' => ProviderModelKind::Audio,
            'moderation' => ProviderModelKind::Moderation,
            'rerank', 'video' => ProviderModelKind::Other,
            default => null,
        };
    }

    /**
     * Together lists per-million prices as `pricing.input` / `pricing.output`.
     *
     * @param  array<mixed>  $model
     *
     * @return array{input: float, output: float, cache_read: float|null, cache_write: float|null}|null
     */
    private function pricing(array $model): ?array
    {
        $pricing = $model['pricing'] ?? null;

        if (! is_array($pricing) || ! is_numeric($pricing['input'] ?? null) || ! is_numeric($pricing['output'] ?? null)) {
            return null;
        }

        return [
            'input' => round((float) $pricing['input'], 6),
            'output' => round((float) $pricing['output'], 6),
            'cache_read' => is_numeric($pricing['cached_input'] ?? null) ? round((float) $pricing['cached_input'], 6) : null,
            'cache_write' => null,
        ];
    }
}
