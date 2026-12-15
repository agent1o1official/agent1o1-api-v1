<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Templates\TemplateType;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/** Create the ready-made agents, Playbooks, pages and collections every workspace starts from, from the files in templates. */
class TemplateSeeder extends Seeder
{
    private const array DETAILS = ['name', 'description', 'category', 'icon', 'color'];

    /**
     * Create each one that doesn't exist yet; ones already there are left alone, so admin edits survive.
     */
    public function run(): void
    {
        foreach (['agents' => TemplateType::Agent, 'workflows' => TemplateType::Workflow, 'pages' => TemplateType::Page] as $file => $type) {
            foreach ($this->read($file) as $position => $row) {
                Template::withTrashed()->firstOrCreate(['workspace_id' => null, 'slug' => $row['slug']], Cast::array([
                    ...Arr::only($row, self::DETAILS),
                    'type' => $type,
                    'content' => $row['content'],
                    'is_featured' => $row['is_featured'] ?? false,
                    'sort_order' => $position,
                ]));
            }
        }

        $ids = Template::query()->whereNull('workspace_id')->pluck('id', 'slug');

        foreach ($this->read('collections') as $row) {
            $collection = TemplateCollection::query()->firstOrCreate(['workspace_id' => null, 'slug' => $row['slug']], Cast::array(Arr::only($row, self::DETAILS)));

            foreach ($collection->wasRecentlyCreated ? array_values(Cast::array($row['items'])) : [] as $position => $slug) {
                if ($ids->has(Cast::string($slug))) {
                    $collection->items()->create(['template_id' => $ids->get(Cast::string($slug)), 'position' => $position]);
                }
            }
        }
    }

    /**
     * Read a file of templates.
     *
     * @return list<array<string, mixed>>
     */
    private function read(string $file): array
    {
        return Cast::rows(File::json(__DIR__."/templates/{$file}.json", JSON_THROW_ON_ERROR));
    }
}
