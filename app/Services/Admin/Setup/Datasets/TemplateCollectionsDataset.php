<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/** The platform's template collections; the code owns them, so their details and items follow the file, in its order. */
final class TemplateCollectionsDataset extends SetupDatasetBase
{
    private const array DETAILS = ['name', 'description', 'category', 'icon', 'color'];

    /** Get its key. */
    public function key(): string
    {
        return 'template-collections';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Template collections';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Code;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['templates'];
    }

    /** Count its rows. */
    public function rows(): int
    {
        return TemplateCollection::query()->whereNull('workspace_id')->count();
    }

    /** Write the collections and rebuild their items, skipping a template that is gone. */
    public function apply(): void
    {
        $ids = Template::query()->whereNull('workspace_id')->pluck('id', 'slug');

        foreach ($this->collections() as $row) {
            $collection = TemplateCollection::query()->updateOrCreate(['workspace_id' => null, 'slug' => Cast::string($row['slug'] ?? '')], Cast::array(Arr::only($row, self::DETAILS)));
            $collection->items()->delete();
            $position = 0;

            foreach (Cast::strings($row['items'] ?? []) as $slug) {
                if ($ids->has($slug)) {
                    $collection->items()->create(['template_id' => $ids->get($slug), 'position' => $position++]);
                }
            }
        }
    }

    /**
     * Find collections listed twice or naming a template that isn't in the files.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $known = [];

        foreach (['agents', 'workflows', 'pages'] as $file) {
            foreach (Cast::rows(File::json($this->setupPath("templates/{$file}.json"), JSON_THROW_ON_ERROR)) as $template) {
                $known[] = Cast::string($template['slug'] ?? '');
            }
        }

        $problems = array_map(fn (string $slug): string => "Collection [{$slug}] appears more than once.", $this->duplicates(array_column($this->collections(), 'slug')));

        foreach ($this->collections() as $row) {
            foreach (array_diff(Cast::strings($row['items'] ?? []), $known) as $missing) {
                $problems[] = 'Collection ['.Cast::string($row['slug'] ?? '?')."] lists [{$missing}], which is not a template.";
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
        return [$this->setupPath('templates/collections.json')];
    }

    /**
     * Get the collections.
     *
     * @return list<array<string, mixed>>
     */
    private function collections(): array
    {
        return Cast::rows(File::json($this->setupPath('templates/collections.json'), JSON_THROW_ON_ERROR));
    }
}
