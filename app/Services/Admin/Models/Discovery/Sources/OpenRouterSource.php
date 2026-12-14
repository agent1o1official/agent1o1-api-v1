<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Services\Admin\Models\Discovery\DiscoveredModel;
use App\Services\Admin\Models\OpenRouterPrices;
use App\Services\Integrations\Nodes\Cast;

/**
 * OpenRouter's public model list: the richest one there is (context,
 * modalities, supported parameters and list prices), which is why the other
 * providers' rows are enriched from it.
 */
class OpenRouterSource extends ConfiguredSource
{
    public function fetch(): array
    {
        $models = $this->request('bearer', $this->key())->get((string) $this->url())->throw()->json('data', []);
        $found = [];

        foreach ((array) $models as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null) || $model['id'] === '') {
                continue;
            }

            $id = $model['id'];
            $inputs = $this->stringList(Cast::array($model['architecture'] ?? null)['input_modalities'] ?? null);
            $outputs = $this->stringList(Cast::array($model['architecture'] ?? null)['output_modalities'] ?? null);
            $parameters = $this->stringList($model['supported_parameters'] ?? null);
            $pricing = OpenRouterPrices::perMillion(is_array($model['pricing'] ?? null) ? Cast::array($model['pricing']) : null);

            $found[] = new DiscoveredModel(
                provider: $this->provider,
                modelId: $id,
                displayName: is_string($model['name'] ?? null) ? $model['name'] : null,
                brand: str_contains($id, '/') ? strtolower((string) strstr($id, '/', true)) : null,
                kind: $this->classify($id, $inputs, $outputs),
                contextWindow: $this->positiveInt($model['context_length'] ?? null),
                maxOutputTokens: $this->positiveInt(Cast::array($model['top_provider'] ?? null)['max_completion_tokens'] ?? null),
                inputModalities: $inputs,
                outputModalities: $outputs,
                capabilities: $parameters === null && $inputs === null ? null : [
                    'tool_use' => in_array('tools', $parameters ?? [], true),
                    'vision' => in_array('image', $inputs ?? [], true),
                    'reasoning' => in_array('reasoning', $parameters ?? [], true),
                    'structured_output' => in_array('structured_outputs', $parameters ?? [], true) || in_array('response_format', $parameters ?? [], true),
                ],
                pricing: $pricing,
                isFree: str_ends_with($id, ':free') || ($pricing !== null && $pricing['input'] == 0 && $pricing['output'] == 0),
                raw: $this->trimRaw($model),
            );
        }

        return $found;
    }
}
