<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Enums\Templates\TemplateType;
use App\Models\Templates\Template;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * The ready-made agents, Playbooks and pages every workspace starts from; the code's, except what an admin changed.
 *
 * One an admin took off the catalogue stays off: a sync never brings it back.
 */
final class TemplatesDataset extends SetupDatasetBase
{
    private const array DETAILS = ['name', 'description', 'category', 'icon', 'color'];

    private const array FILES = ['agents' => TemplateType::Agent, 'workflows' => TemplateType::Workflow, 'pages' => TemplateType::Page];

    /** Get its key. */
    public function key(): string
    {
        return 'templates';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Templates';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Shared;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return Template::query()->whereNull('workspace_id')->count();
    }

    /** Write the templates, leaving what an admin changed or took off. */
    public function apply(): void
    {
        foreach (self::FILES as $file => $type) {
            foreach ($this->read($file) as $position => $row) {
                $values = Cast::array([...Arr::only($row, self::DETAILS), 'type' => $type, 'content' => $row['content'] ?? [], 'is_featured' => $row['is_featured'] ?? false, 'sort_order' => $position]);
                $template = Template::withTrashed()->firstOrNew(['workspace_id' => null, 'slug' => Cast::string($row['slug'] ?? '')]);

                if (! $template->trashed()) {
                    $template->fill($template->exists ? $template->withoutAdminEdited($values) : $values)->save();
                }
            }
        }
    }

    /**
     * Find templates listed twice or without content.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];
        $slugs = [];

        foreach (array_keys(self::FILES) as $file) {
            foreach ($this->read($file) as $row) {
                $slugs[] = Cast::string($row['slug'] ?? '');

                foreach ($this->missing($row, ['slug', 'name', 'content']) as $field) {
                    $problems[] = "A template in {$file}.json [".Cast::string($row['slug'] ?? '?')."] has no {$field}.";
                }
            }
        }

        return [...$problems, ...array_map(fn (string $slug): string => "Template [{$slug}] appears more than once.", $this->duplicates($slugs))];
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return array_map(fn (string $file): string => $this->setupPath("templates/{$file}.json"), array_keys(self::FILES));
    }

    /**
     * Read a template file.
     *
     * @return list<array<string, mixed>>
     */
    private function read(string $file): array
    {
        return Cast::rows(File::json($this->setupPath("templates/{$file}.json"), JSON_THROW_ON_ERROR));
    }
}
