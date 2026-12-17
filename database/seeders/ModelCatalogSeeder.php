<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Ai\ModelCatalog;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use Illuminate\Database\Seeder;

/** Create the model catalogue and its routes from model-catalog.php. */
class ModelCatalogSeeder extends Seeder
{
    /**
     * Update each model's description and add routes it lacks; routes already there keep their admin settings.
     *
     * A new model starts switched on only when one of its routes is, so none is offered that can't run; after that,
     * whether it is on is the admin's.
     *
     * A new internal model whose enabled routes have no platform key gets its first runnable route enabled instead.
     */
    public function run(): void
    {
        /** @var array{models: list<array{slug: string, display_name: string, brand: string, capabilities: array<string, mixed>, internal?: bool, routes: list<array<string, mixed>>}>, details: array<string, array<string, mixed>>} $definitions */
        $definitions = require __DIR__.'/model-catalog.php';

        foreach ($definitions['models'] as $sort => $model) {
            $catalog = ModelCatalog::query()->firstOrNew(['slug' => $model['slug']]);
            $isNew = ! $catalog->exists;

            $routes = $isNew && ($model['internal'] ?? false) ? $this->runnableFirst($model['routes']) : $model['routes'];

            $catalog->fill([
                ...$isNew ? ['is_active' => array_filter($routes, fn (array $route): bool => (bool) ($route['is_enabled'] ?? true)) !== []] : [],
                'display_name' => $model['display_name'],
                'brand' => $model['brand'],
                'capabilities' => $model['capabilities'],
                'is_internal' => $model['internal'] ?? false,
                ...$isNew ? ['sort_order' => $sort] : [],
                ...$definitions['details'][$model['slug']] ?? [],
            ])->save();

            foreach ($routes as $route) {
                $catalog->routes()->firstOrCreate(['execution_provider' => $route['execution_provider'], 'execution_model_id' => $route['execution_model_id']], $route);
            }
        }
    }

    /**
     * Enable the first route the platform has a key for, when none of the enabled ones does.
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
