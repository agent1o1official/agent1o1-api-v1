<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Models\Ai\ModelCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** List the models workspaces can pick, with the routes that serve each. */
final readonly class OfferedModels
{
    /**
     * Get the public models that have an enabled route.
     *
     * @return Collection<int, ModelCatalog>
     */
    public function all(): Collection
    {
        return ModelCatalog::query()
            ->where('is_active', true)
            ->where('is_internal', false)
            ->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->filter(fn (ModelCatalog $entry): bool => $entry->routes->isNotEmpty())
            ->values();
    }
}
