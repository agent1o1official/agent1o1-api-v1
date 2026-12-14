<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Data\Integrations\NodeDescriptor;
use App\Models\Integrations\CatalogNodeOverride;
use App\Models\Integrations\NodeCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** List the nodes the builder offers, with the icon and colour of their category. */
final readonly class NodeCatalog
{
    public function __construct(
        private NodeRegistry $registry,
    ) {}

    /**
     * Get the nodes, optionally of one category or matching a search.
     *
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    public function entries(?string $category = null, ?string $search = null): Collection
    {
        $categories = NodeCategory::query()->get()->keyBy('slug');
        $overrides = CatalogNodeOverride::query()->get()->keyBy('node_type');

        return collect($this->registry->descriptors())
            ->when($category !== null && $category !== '', fn (Collection $nodes): Collection => $nodes->filter(fn (NodeDescriptor $node): bool => $node->category === $category))
            ->when($search !== null && $search !== '', fn (Collection $nodes): Collection => $nodes->filter(fn (NodeDescriptor $node): bool => Str::contains("{$node->type} {$node->name} {$node->description}", (string) $search, ignoreCase: true)))
            ->reject(fn (NodeDescriptor $node): bool => $overrides->get($node->type)?->status === 'hidden')
            ->map(fn (NodeDescriptor $node): array => [...$this->entry($node, $categories->get($node->category)), 'flag' => $overrides->get($node->type)?->status, 'flag_note' => $overrides->get($node->type)?->note])
            ->values();
    }

    /**
     * Describe one node for the builder.
     *
     * @return array<string, mixed>
     */
    private function entry(NodeDescriptor $node, ?NodeCategory $category): array
    {
        return [
            'type' => $node->type,
            'category' => $node->category,
            'name' => $node->name,
            'description' => $node->description,
            'config_schema' => $node->configSchema,
            'output_schema' => $node->outputSchema,
            'icon' => $node->icon ?? $category?->icon,
            'color' => $category?->color,
            'requires_connector' => $node->requiresConnector,
            'node_kind' => 'action',
            'is_custom' => false,
            'listed' => true,
        ];
    }
}
