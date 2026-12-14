<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Enums\Admin\ProviderModelKind;
use App\Services\Admin\Models\Discovery\DiscoveredModel;
use App\Services\Integrations\Nodes\Cast;

/**
 * Google's Gemini API model list, followed page by page (`nextPageToken`).
 * `supportedGenerationMethods` says what a model is for.
 */
class GeminiSource extends ConfiguredSource
{
    public function fetch(): array
    {
        $found = [];
        $token = null;

        for ($page = 0; $page < $this->maxPages(); $page++) {
            $body = $this->request('gemini', $this->key())
                ->get((string) $this->url(), array_filter(['pageSize' => 1000, 'pageToken' => $token]))
                ->throw()
                ->json();
            $body = Cast::array($body);

            foreach ((array) ($body['models'] ?? []) as $model) {
                if (! is_array($model) || ! is_string($model['name'] ?? null) || $model['name'] === '') {
                    continue;
                }

                $id = str_starts_with($model['name'], 'models/') ? substr($model['name'], 7) : $model['name'];
                $methods = $this->stringList($model['supportedGenerationMethods'] ?? null) ?? [];

                $found[] = new DiscoveredModel(
                    provider: $this->provider,
                    modelId: $id,
                    displayName: is_string($model['displayName'] ?? null) ? $model['displayName'] : null,
                    brand: $this->fixedBrand() ?? 'google',
                    kind: $this->classify($id, null, null, $this->kindHint($methods)),
                    contextWindow: $this->positiveInt($model['inputTokenLimit'] ?? null),
                    maxOutputTokens: $this->positiveInt($model['outputTokenLimit'] ?? null),
                    capabilities: isset($model['thinking']) && is_bool($model['thinking']) ? ['reasoning' => $model['thinking']] : null,
                    raw: $this->trimRaw($model),
                );
            }

            $token = $body['nextPageToken'] ?? null;

            if (! is_string($token) || $token === '') {
                break;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $methods  lower-cased
     */
    private function kindHint(array $methods): ?ProviderModelKind
    {
        if (in_array('generatecontent', $methods, true)) {
            return null;
        }

        if (in_array('embedcontent', $methods, true) || in_array('embedtext', $methods, true)) {
            return ProviderModelKind::Embedding;
        }

        return null;
    }
}
