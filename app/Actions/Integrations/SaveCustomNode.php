<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Models\Auth\User;
use App\Models\Integrations\CustomNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Str;

/** Create or change a workspace's custom node. */
final readonly class SaveCustomNode
{
    /**
     * Save it; a new node's type is made from its name, unique in the workspace.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Workspace $workspace, User $user, array $attributes, ?CustomNode $node = null): CustomNode
    {
        if ($node instanceof CustomNode) {
            $node->update($attributes);

            return $node;
        }

        return CustomNode::query()->create([
            ...$attributes,
            'workspace_id' => $workspace->id,
            'created_by' => $user->id,
            'type' => $this->uniqueType($workspace, is_string($attributes['name'] ?? null) ? $attributes['name'] : 'node'),
        ]);
    }

    /** Make a type from the name: my_node, then my_node_2, my_node_3 and so on. */
    private function uniqueType(Workspace $workspace, string $name): string
    {
        $base = Str::slug($name, '_');
        $base = $base === '' ? 'node' : $base;
        $type = $base;
        $suffix = 1;

        while (CustomNode::query()->whereBelongsTo($workspace)->where('type', $type)->exists()) {
            $type = $base.'_'.++$suffix;
        }

        return $type;
    }
}
