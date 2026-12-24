<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Enums\Admin\ProviderModelKind;
use App\Services\Admin\Models\Discovery\DiscoveredModel;

/**
 * The models an Azure OpenAI resource offers (`GET {resource}/openai/models`),
 * read with its `api-key`. What a model is for comes from its
 * `capabilities`; retired models are left out. A model still has to be
 * deployed in Azure before a route can use it.
 */
class AzureSource extends ConfiguredSource
{
    public function fetch(): array
    {
        $models = $this->request('api-key', $this->key())
            ->get((string) $this->url(), ['api-version' => $this->config['api_version'] ?? '2024-10-21'])
            ->throw()
            ->json('data', []);
        $found = [];

        foreach ((array) $models as $model) {
            if (! is_array($model) || ! is_string($model['id'] ?? null) || $model['id'] === '') {
                continue;
            }

            if (in_array($model['lifecycle_status'] ?? null, ['deprecated', 'retired'], true)) {
                continue;
            }

            $capabilities = (array) ($model['capabilities'] ?? []);
            $hint = match (true) {
                ($capabilities['chat_completion'] ?? false) === true => null,
                ($capabilities['embeddings'] ?? false) === true => ProviderModelKind::Embedding,
                default => null,
            };

            $found[] = new DiscoveredModel(
                provider: $this->provider,
                modelId: $model['id'],
                displayName: null,
                brand: $this->fixedBrand() ?? $this->guessBrand($model['id']),
                kind: $this->classify($model['id'], null, null, $hint),
                raw: $this->trimRaw($model),
            );
        }

        return $found;
    }

    protected function url(): ?string
    {
        $base = $this->config['url'] ?? config('ai.providers.azure.url');

        return is_string($base) && $base !== '' ? rtrim($base, '/').'/openai/models' : null;
    }
}
