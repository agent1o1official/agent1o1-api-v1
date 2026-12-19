<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Integrations\Nodes\Cast;

/**
 * The model catalogue and its routes; the code's descriptions, except what an admin changed.
 *
 * Whether a model is on and each route's priority and switch are the admin's once they exist. A new model starts on
 * only when one of its routes is, and a new internal model whose switched-on routes have no platform key gets its
 * first runnable route switched on instead, so the app's built-in models work on a fresh install.
 */
final class ModelCatalogDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'model-catalog';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Model catalogue';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Shared;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return ModelCatalog::query()->count();
    }

    /** Write the models and add the routes they lack. */
    public function apply(): void
    {
        $definitions = $this->definitions();

        foreach ($definitions['models'] as $sort => $model) {
            $catalog = ModelCatalog::query()->firstOrNew(['slug' => $model['slug']]);
            $isNew = ! $catalog->exists;
            $routes = $isNew && $model['internal'] ? $this->runnableFirst($model['routes']) : $model['routes'];
            $values = [
                'display_name' => $model['display_name'],
                'brand' => $model['brand'],
                'capabilities' => $model['capabilities'],
                'is_internal' => $model['internal'],
                ...Cast::array($definitions['details'][$model['slug']] ?? []),
            ];

            $catalog->fill($isNew ? [...$values, 'sort_order' => $sort, 'is_active' => array_filter($routes, fn (array $route): bool => (bool) ($route['is_enabled'] ?? true)) !== []] : $catalog->withoutAdminEdited($values))->save();

            foreach ($routes as $route) {
                $catalog->routes()->firstOrCreate(['execution_provider' => $route['execution_provider'], 'execution_model_id' => $route['execution_model_id']], $route);
            }
        }

        ModelCatalogResolver::forgetAll();
    }

    /**
     * Find models listed twice.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return array_map(fn (string $slug): string => "Model [{$slug}] appears more than once.", $this->duplicates(array_column($this->definitions()['models'], 'slug')));
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('model-catalog.php')];
    }

    /**
     * Get the models and their details.
     *
     * @return array{models: list<array{slug: string, display_name: string, brand: string, capabilities: array<array-key, mixed>, internal: bool, routes: list<array<string, mixed>>}>, details: array<array-key, mixed>}
     */
    private function definitions(): array
    {
        $data = Cast::array(require $this->setupPath('model-catalog.php'));
        $models = array_map(fn (array $model): array => [
            'slug' => Cast::string($model['slug'] ?? ''),
            'display_name' => Cast::string($model['display_name'] ?? ''),
            'brand' => Cast::string($model['brand'] ?? ''),
            'capabilities' => Cast::array($model['capabilities'] ?? []),
            'internal' => (bool) ($model['internal'] ?? false),
            'routes' => Cast::rows($model['routes'] ?? []),
        ], Cast::rows($data['models'] ?? []));

        return ['models' => $models, 'details' => Cast::array($data['details'] ?? [])];
    }

    /**
     * Switch on the first route the platform has a key for, when none of the switched-on ones has.
     *
     * @param  list<array<string, mixed>>  $routes
     *
     * @return list<array<string, mixed>>
     */
    private function runnableFirst(array $routes): array
    {
        $hasKey = fn (array $route): bool => is_string($route['execution_provider'] ?? null) && ModelCatalogResolver::providerIsConfigured($route['execution_provider']);
        $enabled = array_filter($routes, fn (array $route): bool => (bool) ($route['is_enabled'] ?? true));

        if (array_filter($enabled, $hasKey) !== []) {
            return $routes;
        }

        $runnable = array_key_first(array_filter($routes, $hasKey));

        return $runnable === null ? $routes : array_map(fn (array $route, int $index): array => [...$route, 'is_enabled' => $index === $runnable], $routes, array_keys($routes));
    }
}
