<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which catalog entry a discovered model most likely is, so an import adds
 * it as another route of that entry instead of making a duplicate. A model
 * matches an entry when one of the entry's routes, or its slug, has the
 * same canonical key. The lookup is built once (two queries) and reused for
 * every model asked about.
 */
class ProviderModelMatcher
{
    /**
     * @var array<string, string>|null canonical key => catalog id
     */
    private ?array $map = null;

    /**
     * @var array<string, ModelCatalog>
     */
    private array $catalog = [];

    public function suggestionFor(ProviderListing $model): ?ModelCatalog
    {
        if ($model->model_catalog_id !== null) {
            return $this->catalogEntry($model->model_catalog_id);
        }

        $id = $this->map()[$model->canonical_key] ?? null;

        return $id === null ? null : $this->catalogEntry($id);
    }

    /**
     * The same model as other providers list it.
     *
     * @return Collection<int, ProviderListing>
     */
    public function siblings(ProviderListing $model): Collection
    {
        return ProviderListing::query()
            ->where('canonical_key', $model->canonical_key)
            ->whereKeyNot($model->getKey())
            ->orderBy('provider')
            ->get();
    }

    /**
     * How many other providers list each of these canonical keys.
     *
     * @param  list<string>  $keys
     *
     * @return array<string, int>
     */
    public function siblingCounts(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return ProviderListing::query()
            ->whereIn('canonical_key', array_values(array_unique($keys)))
            ->selectRaw('canonical_key, count(*) as aggregate')
            ->groupBy('canonical_key')
            ->toBase()->get()
            ->mapWithKeys(fn (object $row): array => [Cast::string($row->canonical_key ?? '') => max(0, Cast::int($row->aggregate ?? 0) - 1)])
            ->all();
    }

    /**
     * Drops the lookup, after an import has added entries or routes.
     */
    public function forget(): void
    {
        $this->map = null;
        $this->catalog = [];
    }

    /**
     * @return array<string, string>
     */
    private function map(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        $map = [];
        $routed = [];

        foreach (ModelCatalog::query()->get() as $entry) {
            $this->catalog[$entry->id] = $entry;
            $map[CanonicalModelKey::from($entry->slug)] ??= $entry->id;
        }

        // A route names the model exactly, so it outranks a slug that merely looks alike.
        foreach (ModelRoute::query()->orderBy('priority')->get(['model_catalog_id', 'execution_model_id']) as $route) {
            $key = CanonicalModelKey::from($route->execution_model_id);

            if (! isset($routed[$key])) {
                $map[$key] = $route->model_catalog_id;
                $routed[$key] = true;
            }
        }

        return $this->map = $map;
    }

    private function catalogEntry(string $id): ?ModelCatalog
    {
        if ($this->map === null) {
            $this->map();
        }

        if (! array_key_exists($id, $this->catalog)) {
            $found = ModelCatalog::query()->find($id);

            if ($found instanceof ModelCatalog) {
                $this->catalog[$id] = $found;
            }

            return $found;
        }

        return $this->catalog[$id];
    }
}
