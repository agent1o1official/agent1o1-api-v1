<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Enums\Integrations\CoreCategory;
use App\Enums\Integrations\NodeCategoryKind;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The built-in node categories, one per CoreCategory case; the code owns them, so a sync writes them as the code has them. */
final class NodeCategoriesDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'node-categories';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Built-in node categories';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Code;
    }

    /** Get the fewest rows it may have: one per built-in category. */
    public function minimumRows(): int
    {
        return count(CoreCategory::cases());
    }

    /** Count its rows. */
    public function rows(): int
    {
        return NodeCategory::query()->where('kind', NodeCategoryKind::Core)->count();
    }

    /** Write the categories. */
    public function apply(): void
    {
        foreach ($this->categories() as $category) {
            NodeCategory::query()->updateOrCreate(['slug' => $category['enum']->value], [
                'name' => $category['enum']->label(),
                'kind' => NodeCategoryKind::Core,
                'icon' => $category['icon'],
                'color' => $category['color'],
                'description' => $category['description'],
                'sort_order' => $category['sort_order'],
            ]);
        }
    }

    /**
     * Find categories listed twice or missing.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $slugs = array_map(fn (array $category): string => $category['enum']->value, $this->categories());
        $problems = array_map(fn (string $slug): string => "Built-in category [{$slug}] appears more than once.", $this->duplicates($slugs));

        foreach (CoreCategory::cases() as $case) {
            if (! in_array($case->value, $slugs, true)) {
                $problems[] = "Built-in category [{$case->value}] has no entry.";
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
        return [$this->setupPath('node-categories.php')];
    }

    /**
     * Get the categories.
     *
     * @return list<array{enum: CoreCategory, icon: string, color: string, description: string, sort_order: int}>
     */
    private function categories(): array
    {
        $categories = [];

        foreach (Cast::rows(require $this->setupPath('node-categories.php')) as $row) {
            if (($row['enum'] ?? null) instanceof CoreCategory) {
                $categories[] = ['enum' => $row['enum'], 'icon' => Cast::string($row['icon'] ?? ''), 'color' => Cast::string($row['color'] ?? ''), 'description' => Cast::string($row['description'] ?? ''), 'sort_order' => Cast::int($row['sort_order'] ?? 0)];
            }
        }

        return $categories;
    }
}
