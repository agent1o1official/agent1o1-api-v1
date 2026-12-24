<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Data\Integrations\NodeDescriptor;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** List every node type the draft can use. */
final class ListAvailableNodesTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'list_available_nodes';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "List every node type you can add to the draft: triggers, integrations, AI and data nodes, and flow-logic nodes (loop, subflow, wait, human_approval, join_paths). Each entry gives the 'type' to use in add_node, its category, name, and description.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->json(array_map(fn (NodeDescriptor $node): array => [
            'type' => $node->type,
            'name' => $node->name,
            'description' => $node->description,
            'category' => $node->category,
        ], array_values(array_filter(resolve(NodeRegistry::class)->descriptors(), fn (NodeDescriptor $node): bool => $node->listed))));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
