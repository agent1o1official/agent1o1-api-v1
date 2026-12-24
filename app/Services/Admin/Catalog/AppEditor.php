<?php

declare(strict_types=1);

namespace App\Services\Admin\Catalog;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Integrations\CatalogNodeOverride;
use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use App\Models\Runs\NodeRun;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * One app as super admins edit it: its place in the Apps panel, its connector, who uses it, and its nodes.
 *
 * Every change is audited with a reason, and a change can be undone from its
 * history, one step at a time.
 */
final readonly class AppEditor
{
    /** The app fields a change may touch. */
    public const array FIELDS = ['name', 'description', 'icon', 'color', 'status', 'status_note', 'sort_order', 'functions', 'vendor'];

    public function __construct(private AdminAudit $audit, private NodeRegistry $registry, private CatalogAdmin $catalog) {}

    /**
     * Show an app with its connector and nodes.
     *
     * @return array<string, mixed>
     */
    public function show(NodeCategory $category): array
    {
        $connector = Connector::query()->where('key', $category->getAttribute('slug'))->first();

        return [...$category->toArray(), 'connector' => $connector?->only(['id', 'key', 'name', 'is_active', 'is_featured']), 'nodes' => $this->nodes($category), 'impact' => $this->impact($category)];
    }

    /**
     * Change an app's fields.
     *
     * @param  array<string, mixed>  $changes
     */
    public function update(SuperAdmin $actor, NodeCategory $category, array $changes, string $reason, string $action = 'catalog.app.updated'): NodeCategory
    {
        $original = $category->getAttributes();
        $category->fill(array_intersect_key($changes, array_flip(self::FIELDS)))->markDirtyAsAdminEdited();
        $category->save();
        $this->audit->recordChanges($actor, $action, $category, $original, $reason);

        return $category;
    }

    /** Move an app one place up or down in the panel. */
    public function move(SuperAdmin $actor, NodeCategory $category, string $direction, string $reason): void
    {
        $ordered = NodeCategory::query()->orderBy('sort_order')->orderBy('name')->get();
        $index = $ordered->search(fn (NodeCategory $item): bool => $item->id === $category->id);
        $swap = $ordered->get(is_int($index) ? ($direction === 'up' ? $index - 1 : $index + 1) : -1);

        if (! $swap instanceof NodeCategory || ! is_int($index)) {
            return;
        }

        DB::transaction(function () use ($ordered): void {
            foreach ($ordered->values() as $position => $item) {
                $item->fill(['sort_order' => $position])->markDirtyAsAdminEdited();
                $item->save();
            }
        });
        $mine = Cast::int($category->refresh()->getAttribute('sort_order'));
        $theirs = Cast::int($swap->refresh()->getAttribute('sort_order'));
        $category->update(['sort_order' => $theirs]);
        $swap->update(['sort_order' => $mine]);
        $this->audit->record($actor, 'catalog.app.moved', $category, ['sort_order' => $mine], ['sort_order' => $theirs], $reason);
    }

    /**
     * Count who would notice a change to an app: connected accounts and recent runs of its nodes.
     *
     * @return array{connected_accounts: int, workspaces: int, node_runs_last_30_days: int}
     */
    public function impact(NodeCategory $category): array
    {
        $connector = Connector::query()->where('key', $category->getAttribute('slug'))->withCount('credentials')->first();
        $types = array_keys($this->nodeTypes($category));

        return [
            'connected_accounts' => Cast::int($connector?->getAttribute('credentials_count') ?? 0),
            'workspaces' => $connector === null ? 0 : $connector->credentials()->distinct()->count('workspace_id'),
            'node_runs_last_30_days' => $types === [] ? 0 : NodeRun::query()->whereIn('type', $types)->where('created_at', '>=', now()->subDays(30))->count(),
        ];
    }

    /**
     * Get an app's change history, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function history(NodeCategory $category, int $limit = 20): array
    {
        return array_values(SuperAdminAuditLog::query()->with('admin')->where('subject_type', 'node_category')->where('subject_id', $category->id)->orderByDesc('sequence')->limit($limit)->get()
            ->map(fn (SuperAdminAuditLog $entry): array => ['id' => $entry->id, 'action' => $entry->getAttribute('action'), 'before' => $entry->before, 'after' => $entry->after, 'reason' => $entry->getAttribute('reason'), 'by' => $entry->admin->name ?? $entry->getAttribute('actor_label'), 'at' => $entry->created_at])->all());
    }

    /**
     * Undo one change, putting back what it replaced.
     *
     * @throws AdminRefused
     */
    public function revert(SuperAdmin $actor, NodeCategory $category, SuperAdminAuditLog $entry, string $reason): NodeCategory
    {
        if ($entry->getAttribute('subject_id') !== $category->id || $entry->before === null) {
            throw new AdminRefused('That change can\'t be undone here.', 422);
        }

        return $this->update($actor, $category, $entry->before, $reason, 'catalog.app.reverted');
    }

    /**
     * Change many apps at once: their status, which function or vendor they are filed under, or whether their connector is featured or on; an app without a connector is skipped for those.
     *
     * @param  list<string>  $ids
     */
    public function bulk(SuperAdmin $actor, array $ids, string $field, mixed $value, string $reason): int
    {
        $count = 0;

        foreach (NodeCategory::query()->whereKey($ids)->get() as $category) {
            $connectorField = ['featured' => 'is_featured', 'active' => 'is_active'][$field] ?? null;

            if ($connectorField === null) {
                $this->update($actor, $category, [$field => $value], $reason, 'catalog.app.bulk_updated');
                $count++;

                continue;
            }

            $connector = Connector::query()->where('key', $category->getAttribute('slug'))->first();

            if ($connector instanceof Connector) {
                $this->catalog->change($actor, $connector, [$connectorField => $value], 'catalog.connector.updated', $reason);
                $count++;
            }
        }

        return $count;
    }

    /**
     * List an app's nodes with any flag set on them.
     *
     * @return list<array{type: string, name: string, status: ?string, note: ?string}>
     */
    public function nodes(NodeCategory $category): array
    {
        $overrides = CatalogNodeOverride::query()->get()->keyBy('node_type');
        $nodes = [];

        foreach ($this->nodeTypes($category) as $type => $name) {
            $override = $overrides->get($type);
            $nodes[] = ['type' => $type, 'name' => $name, 'status' => $override?->status, 'note' => $override?->note];
        }

        return $nodes;
    }

    /** Flag one node as beta, deprecated or hidden, or clear its flag. */
    public function setNodeStatus(SuperAdmin $actor, NodeCategory $category, string $type, ?string $status, ?string $note, string $reason): void
    {
        if (! array_key_exists($type, $this->nodeTypes($category))) {
            throw new AdminRefused('That node is not part of this app.', 404);
        }

        $before = CatalogNodeOverride::query()->where('node_type', $type)->first()?->only(['status', 'note']);

        if ($status === null) {
            CatalogNodeOverride::query()->where('node_type', $type)->delete();
        } else {
            CatalogNodeOverride::query()->updateOrCreate(['node_type' => $type], ['status' => $status, 'note' => $note]);
        }

        $this->audit->record($actor, 'catalog.node.status_changed', $category, $before, ['node_type' => $type, 'status' => $status, 'note' => $note], $reason);
    }

    /**
     * Get an app's node types and names.
     *
     * @return array<string, string>
     */
    private function nodeTypes(NodeCategory $category): array
    {
        $types = [];

        foreach ($this->registry->descriptors() as $node) {
            if ($node->category === $category->getAttribute('slug')) {
                $types[$node->type] = $node->name;
            }
        }

        return $types;
    }
}
