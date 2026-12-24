<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Enums\Admin\ProviderModelKind;
use App\Services\Admin\Models\Discovery\DiscoveredModel;
use App\Services\Integrations\Nodes\Cast;

/**
 * Amazon Bedrock's foundation models (`GET /foundation-models` in the
 * region of `config('ai.providers.bedrock.region')`), read with a Bedrock
 * API key (`AWS_BEARER_TOKEN_BEDROCK`). Signed IAM requests need the AWS
 * SDK, which is not installed, so without an API key the source is
 * unavailable.
 */
class BedrockSource extends ConfiguredSource
{
    public function fetch(): array
    {
        $models = $this->request('bearer', $this->key())->get((string) $this->url())->throw()->json('modelSummaries', []);
        $found = [];

        foreach ((array) $models as $model) {
            if (! is_array($model) || ! is_string($model['modelId'] ?? null) || $model['modelId'] === '') {
                continue;
            }

            if ((Cast::array($model['modelLifecycle'] ?? null)['status'] ?? 'ACTIVE') !== 'ACTIVE') {
                continue;
            }

            $inputs = $this->stringList($model['inputModalities'] ?? null);
            $outputs = $this->stringList($model['outputModalities'] ?? null);

            $found[] = new DiscoveredModel(
                provider: $this->provider,
                modelId: $model['modelId'],
                displayName: is_string($model['modelName'] ?? null) ? $model['modelName'] : null,
                brand: is_string($model['providerName'] ?? null) ? strtolower($model['providerName']) : $this->guessBrand($model['modelId']),
                kind: $this->classify($model['modelId'], $inputs, $outputs, in_array('embedding', $outputs ?? [], true) ? ProviderModelKind::Embedding : null),
                inputModalities: $inputs,
                outputModalities: $outputs,
                capabilities: $inputs === null ? null : ['vision' => in_array('image', $inputs, true)],
                raw: $this->trimRaw($model),
            );
        }

        return $found;
    }

    protected function url(): ?string
    {
        $region = $this->config['region'] ?? config('ai.providers.bedrock.region');

        return $this->config['url'] ?? (is_string($region) && $region !== '' ? "https://bedrock.{$region}.amazonaws.com/foundation-models" : null);
    }
}
