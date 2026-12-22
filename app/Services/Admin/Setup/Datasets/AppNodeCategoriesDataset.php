<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Enums\Integrations\NodeCategoryKind;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** One node category per app; the code's, except the fields an admin changed in the catalogue. */
final class AppNodeCategoriesDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'app-node-categories';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'App categories';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Shared;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['node-categories', 'app-taxonomy'];
    }

    /** Count its rows. */
    public function rows(): int
    {
        return NodeCategory::query()->where('kind', NodeCategoryKind::App)->count();
    }

    /** Write the categories, leaving what an admin changed. */
    public function apply(): void
    {
        foreach ($this->categories() as $category) {
            $values = [...$category, 'kind' => NodeCategoryKind::App];
            $row = NodeCategory::query()->firstOrNew(['slug' => Cast::string($category['slug'] ?? '')]);
            $row->fill($row->exists ? $row->withoutAdminEdited($values) : $values)->save();
        }
    }

    /**
     * Find apps listed twice or filed under a function or vendor that isn't defined.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $taxonomy = Cast::array(require $this->setupPath('app-taxonomy.php'));
        $functions = Cast::strings(array_column(Cast::rows($taxonomy['functions'] ?? []), 'slug'));
        $vendors = array_column(Cast::rows($taxonomy['vendors'] ?? []), 'slug');
        $problems = array_map(fn (string $slug): string => "App category [{$slug}] appears more than once.", $this->duplicates(array_column($this->categories(), 'slug')));

        foreach ($this->categories() as $category) {
            $slug = Cast::string($category['slug'] ?? '');

            if (array_diff(Cast::strings($category['functions'] ?? []), $functions) !== []) {
                $problems[] = "App category [{$slug}] is filed under a function that isn't defined.";
            }

            if (isset($category['vendor']) && ! in_array($category['vendor'], $vendors, true)) {
                $problems[] = "App category [{$slug}] is filed under a vendor that isn't defined.";
            }
        }

        return $problems;
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('app-node-categories.php'), $this->setupPath('app-taxonomy.php')];
    }

    /**
     * Get the categories.
     *
     * @return list<array<string, mixed>>
     */
    private function categories(): array
    {
        return Cast::rows(require $this->setupPath('app-node-categories.php'));
    }
}
