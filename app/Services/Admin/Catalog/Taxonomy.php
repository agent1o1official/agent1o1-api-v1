<?php

declare(strict_types=1);

namespace App\Services\Admin\Catalog;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Integrations\CatalogFunction;
use App\Models\Integrations\CatalogVendor;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The functions and vendors apps are filed under, kept as data so a new one is a decision, not a deploy; one an app still uses can't be removed. */
final readonly class Taxonomy
{
    public function __construct(private AdminAudit $audit) {}

    /**
     * List both, with how many apps use each.
     *
     * @return array{functions: list<array<string, mixed>>, vendors: list<array<string, mixed>>}
     */
    public function all(): array
    {
        $categories = NodeCategory::query()->get(['functions', 'vendor']);

        return [
            'functions' => array_values(CatalogFunction::query()->orderBy('sort_order')->orderBy('label')->get()->map(fn (CatalogFunction $item): array => [...$item->only(['id', 'slug', 'label', 'sort_order']), 'apps' => $categories->filter(fn (NodeCategory $category): bool => in_array($item->getAttribute('slug'), (array) $category->getAttribute('functions'), true))->count()])->all()),
            'vendors' => array_values(CatalogVendor::query()->orderBy('sort_order')->orderBy('label')->get()->map(fn (CatalogVendor $item): array => [...$item->only(['id', 'slug', 'label', 'sort_order']), 'apps' => $categories->where('vendor', $item->getAttribute('slug'))->count()])->all()),
        ];
    }

    /**
     * Add one.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(SuperAdmin $actor, string $kind, array $attributes, string $reason): Model
    {
        $item = $this->query($kind)->create($attributes);
        $this->audit->record($actor, "catalog.taxonomy.{$kind}.created", $item, null, $attributes, $reason);

        return $item;
    }

    /**
     * Rename or reorder one.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(SuperAdmin $actor, string $kind, string $id, array $changes, string $reason): Model
    {
        $item = $this->query($kind)->findOrFail($id);
        $original = $item->getAttributes();
        $item->fill($changes)->save();
        $this->audit->recordChanges($actor, "catalog.taxonomy.{$kind}.updated", $item, $original, $reason);

        return $item;
    }

    /**
     * Remove one no app uses.
     *
     * @throws AdminRefused
     */
    public function delete(SuperAdmin $actor, string $kind, string $id, string $reason): void
    {
        $item = $this->query($kind)->findOrFail($id);
        $slug = Cast::string($item->getAttribute('slug'));
        $used = $kind === 'functions'
            ? NodeCategory::query()->get(['functions'])->contains(fn (NodeCategory $category): bool => in_array($slug, (array) $category->getAttribute('functions'), true))
            : NodeCategory::query()->where('vendor', $slug)->exists();

        if ($used) {
            throw new AdminRefused('Apps are still filed under this, so move them first.', 409);
        }

        $this->audit->record($actor, "catalog.taxonomy.{$kind}.deleted", $item, $item->only(['slug', 'label']), null, $reason);
        $item->delete();
    }

    /**
     * Get the query for a kind.
     *
     * @return Builder<CatalogFunction>|Builder<CatalogVendor>
     */
    private function query(string $kind): Builder
    {
        return $kind === 'functions' ? CatalogFunction::query() : CatalogVendor::query();
    }
}
