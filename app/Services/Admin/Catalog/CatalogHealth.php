<?php

declare(strict_types=1);

namespace App\Services\Admin\Catalog;

use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use Illuminate\Support\Collection;

/** What is wrong or stale in the catalogue, found by looking: missing descriptions, shared icons, apps not working, and apps nobody connected. */
final readonly class CatalogHealth
{
    /**
     * Look.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function report(): array
    {
        $connectors = Connector::query()->withCount('credentials')->get();
        $icons = $connectors->whereNotNull('icon')->groupBy('icon')->filter(fn (Collection $group): bool => $group->count() > 1);

        return [
            'missing_description' => array_values($connectors->filter(fn (Connector $connector): bool => in_array($connector->getAttribute('description'), [null, ''], true))->map(fn (Connector $connector): array => ['key' => $connector->getAttribute('key'), 'name' => $connector->getAttribute('name')])->all()),
            'shared_icons' => array_values($icons->map(fn (Collection $group, string $icon): array => ['icon' => $icon, 'connectors' => $group->pluck('key')->values()->all()])->all()),
            'never_connected' => array_values($connectors->where('is_active', true)->where('credentials_count', 0)->map(fn (Connector $connector): array => ['key' => $connector->getAttribute('key'), 'name' => $connector->getAttribute('name')])->all()),
            'not_operational' => array_values(NodeCategory::query()->where('status', '!=', 'operational')->get()->map(fn (NodeCategory $category): array => ['slug' => $category->getAttribute('slug'), 'status' => $category->getAttribute('status'), 'note' => $category->getAttribute('status_note')])->all()),
        ];
    }
}
