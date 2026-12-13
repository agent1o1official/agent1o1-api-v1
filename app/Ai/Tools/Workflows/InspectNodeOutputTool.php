<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Workflows\Diagnostics\NodeOutputShapes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Show the output fields a node type is known to produce. */
final class InspectNodeOutputTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'inspect_node_output';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Get the output fields a node type is known to produce (field names and types), so later nodes can reference them as {{ nodes.<key>.<field> }}. Takes a node 'type', or the 'key' of a node in the draft. If the shape isn't known yet, rely on the node's description and check with dry_run_workflow.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->answer(function () use ($request): string {
            $type = $this->optionalStringArgument($request, 'type');
            $key = $this->optionalStringArgument($request, 'key');

            if ($type === null && $key !== null) {
                $types = array_column($this->session->currentGraph()['nodes'], 'type', 'key');
                $type = $types[$key] ?? null;

                if ($type === null) {
                    return "There is no node with key [{$key}] in the draft. Call read_draft to see the current nodes.";
                }
            }

            if ($type === null || ! resolve(NodeRegistry::class)->has($type)) {
                return 'There is no node for type ['.($type ?? '').']. Use list_available_nodes to see valid types.';
            }

            if (isset(InspectNodeSchemaTool::WIRING[$type])) {
                return $this->json(['type' => $type, 'known' => false, 'note' => InspectNodeSchemaTool::WIRING[$type]]);
            }

            $fields = resolve(NodeOutputShapes::class)->schemaFor($this->session->workspace, $type);

            return $fields === null
                ? $this->json(['type' => $type, 'known' => false, 'note' => "No {$type} node has produced output in this workspace yet, so its output fields aren't known. Use the node's description to pick fields, and expect dry_run_workflow to list those references as unverified."])
                : $this->json(['type' => $type, 'known' => true, 'fields' => $fields]);
        });
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->description('The node type, from list_available_nodes.'),
            'key' => $schema->string()->description('Alternatively, the key of a node already in the draft.'),
        ];
    }
}
