<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Integrations\CoreCategory;
use App\Enums\Integrations\NodeCategoryKind;
use App\Models\Integrations\NodeCategory;
use Illuminate\Database\Seeder;

/** Create the built-in node categories and one per app. */
class NodeCategorySeeder extends Seeder
{
    /**
     * Create each category that doesn't exist yet; ones already there are left alone.
     */
    public function run(): void
    {
        /** @var list<array{enum: CoreCategory, icon: string, color: string, description: string, sort_order: int}> $core */
        $core = require __DIR__.'/node-categories.php';

        foreach ($core as $category) {
            NodeCategory::query()->firstOrCreate(['slug' => $category['enum']->value], [
                'name' => $category['enum']->label(),
                'kind' => NodeCategoryKind::Core,
                'icon' => $category['icon'],
                'color' => $category['color'],
                'description' => $category['description'],
                'sort_order' => $category['sort_order'],
            ]);
        }

        /** @var list<array{slug: string, name: string, icon: string, color: string, description: string, sort_order: int}> $apps */
        $apps = require __DIR__.'/app-node-categories.php';

        foreach ($apps as $category) {
            NodeCategory::query()->firstOrCreate(['slug' => $category['slug']], [...$category, 'kind' => NodeCategoryKind::App]);
        }
    }
}
