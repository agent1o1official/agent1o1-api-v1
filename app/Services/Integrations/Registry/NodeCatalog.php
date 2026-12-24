<?php

declare(strict_types=1);

namespace App\Services\Integrations\Registry;

use App\Data\Integrations\AppCapabilities;
use App\Data\Integrations\AppCapability;
use App\Data\Integrations\NodeDescriptor;
use App\Enums\Integrations\CoreCategory;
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
     * Retired and admin-hidden nodes stay in with `listed` false, so saved graphs that hold one still render.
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
            ->map(fn (NodeDescriptor $node): array => $this->withOverride($node, $this->entry($node, $categories->get($node->category)), $overrides))
            ->values();
    }

    /**
     * Get the nodes a category lists: Triggers & Events also lists every app reader that can start a flow.
     *
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    public function inCategory(string $category): Collection
    {
        return $this->withTriggers($category, $this->entries(category: $category));
    }

    /**
     * Get the nodes of every category, keyed by the category's slug.
     *
     * @return Collection<string, Collection<int, non-empty-array<string, mixed>>>
     */
    public function byCategory(): Collection
    {
        $entries = $this->entries();

        return collect($this->registry->descriptors())
            ->map(fn (NodeDescriptor $node): string => $node->category)
            ->push(CoreCategory::TriggersEvents->value)
            ->unique()
            ->mapWithKeys(fn (string $category): array => [$category => $this->withTriggers($category, $entries->where('category', $category)->values())]);
    }

    /**
     * Get the app readers that can start a flow, as Triggers & Events lists them, sorted by name.
     *
     * Each is named for its event ("Gmail: New email") and flagged `trigger_mode`, so the editor adds it with
     * "Activate as flow trigger" already on. It keeps its own type and category.
     *
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    public function triggers(): Collection
    {
        $categories = NodeCategory::query()->get()->keyBy('slug');
        $overrides = CatalogNodeOverride::query()->get()->keyBy('node_type');

        return collect($this->registry->descriptors())
            ->filter(fn (NodeDescriptor $node): bool => $node->supportsTriggerMode && $node->listed && $overrides->get($node->type)?->status !== 'hidden')
            ->map(fn (NodeDescriptor $node): array => $this->withOverride($node, [
                ...$this->entry($node, $categories->get($node->category)),
                'name' => $node->triggerName ?? $node->name,
                'description' => $node->triggerDescription ?? $node->description,
                'trigger_mode' => true,
            ], $overrides))
            ->sortBy('name')
            ->values();
    }

    /** Get what an app offers, without the settings the builder needs: events that start a flow, and actions a step can do. */
    public function offeredBy(string $category): AppCapabilities
    {
        $app = NodeCategory::query()->firstWhere('slug', $category);
        $overrides = CatalogNodeOverride::query()->get()->keyBy('node_type');
        $listed = collect($this->registry->descriptors())
            ->filter(fn (NodeDescriptor $node): bool => $node->category === $category && $node->listed && $overrides->get($node->type)?->status !== 'hidden');

        return new AppCapabilities(
            triggers: array_values($listed
                ->filter(fn (NodeDescriptor $node): bool => $node->isTriggerNode || $node->supportsTriggerMode)
                ->map(fn (NodeDescriptor $node): AppCapability => $this->capability($node, $overrides->get($node->type), $node->triggerName, $node->triggerDescription))
                ->sortBy('name')->all()),
            actions: array_values($listed
                ->reject(fn (NodeDescriptor $node): bool => $node->isTriggerNode)
                ->map(fn (NodeDescriptor $node): AppCapability => $this->capability($node, $overrides->get($node->type)))
                ->sortBy('name')->all()),
            status: $app->status ?? 'operational',
            statusNote: $app?->status_note,
        );
    }

    /**
     * Get every node type of an app, retired and hidden ones too, since saved steps may still use them.
     *
     * @return list<string>
     */
    public function typesOf(string $category): array
    {
        return array_values(array_map(fn (NodeDescriptor $node): string => $node->type, array_filter($this->registry->descriptors(), fn (NodeDescriptor $node): bool => $node->category === $category)));
    }

    /** Describe one trigger or action of an app, under its trigger's name when it has one. */
    private function capability(NodeDescriptor $node, ?CatalogNodeOverride $override, ?string $name = null, ?string $description = null): AppCapability
    {
        return new AppCapability($node->type, $name ?? $node->name, $description ?? $node->description, $override?->status, $override?->note);
    }

    /**
     * Add the trigger readers to a category's nodes when it is Triggers & Events.
     *
     * @param  Collection<int, non-empty-array<string, mixed>>  $nodes
     *
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    private function withTriggers(string $category, Collection $nodes): Collection
    {
        return $category === CoreCategory::TriggersEvents->value ? $nodes->concat($this->triggers())->values() : $nodes;
    }

    /**
     * Add an admin's flag and its note to a node's entry, unlisting it when the admin hid it; the note on a hidden node stays with the admins.
     *
     * @param  array<string, mixed>  $entry
     * @param  Collection<array-key, CatalogNodeOverride>  $overrides
     *
     * @return non-empty-array<string, mixed>
     */
    private function withOverride(NodeDescriptor $node, array $entry, Collection $overrides): array
    {
        $override = $overrides->get($node->type);
        $hidden = $override?->status === 'hidden';

        return [...$entry, 'listed' => $node->listed && ! $hidden, 'flag' => $override?->status, 'flag_note' => $hidden ? null : $override?->note];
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
            'node_kind' => $node->isTriggerNode ? 'trigger' : 'action',
            'supports_trigger' => $node->supportsTriggerMode,
            'is_custom' => false,
            'listed' => $node->listed,
        ];
    }
}
