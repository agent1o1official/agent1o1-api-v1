<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Services\Admin\Models\Discovery\DiscoveredModel;

/**
 * The models pulled onto an Ollama server (`GET /api/tags`), at
 * `config('ai.providers.ollama.url')`.
 */
class OllamaSource extends ConfiguredSource
{
    public function fetch(): array
    {
        $models = $this->request('bearer', $this->key())->get((string) $this->url())->throw()->json('models', []);
        $models = is_array($models) ? $models : [];
        $found = [];

        foreach ($models as $model) {
            $id = is_array($model) ? ($model['name'] ?? $model['model'] ?? null) : null;

            if (! is_array($model) || ! is_string($id) || $id === '') {
                continue;
            }

            $found[] = new DiscoveredModel(
                provider: $this->provider,
                modelId: $id,
                displayName: null,
                brand: $this->guessBrand($id),
                kind: $this->classify($id, null, null),
                raw: $this->trimRaw($model),
            );
        }

        return $found;
    }

    protected function url(): ?string
    {
        $base = $this->config['url'] ?? config('ai.providers.ollama.url');

        return is_string($base) && $base !== '' ? rtrim($base, '/').'/api/tags' : null;
    }
}
