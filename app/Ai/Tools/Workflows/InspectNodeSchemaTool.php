<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Data\Integrations\NodeDescriptor;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Show what a node type's config expects, and for flow logic how to wire it. */
final class InspectNodeSchemaTool extends BuilderTool
{
    /** @var array<string, string> */
    public const array WIRING = [
        'human_approval' => 'Pauses the run until a person approves or rejects. Approval continues along its normal edges; a rejection fails the step, so add an "error" edge to handle it.',
        'wait' => 'Pauses the run until its callback URL is called or the wait times out. A timeout fails the step: add an "error" edge to handle it.',
        'subflow' => 'Runs another published workflow (workflow_id from list_workflows) with "input" keyed by its input names; its outputs come back under its output names. A failed child fails the step.',
        'loop' => 'Runs a published workflow once per item of a list (items_path), and continues when every run finishes, with their results as a list. A path that leads to no list fails the step.',
        'filter' => 'Goes on along normal edges, or ones with the condition "passed", only when the check passes; an edge with the condition "failed" is taken otherwise.',
        'join_paths' => 'Waits for every branch that leads into it before continuing, and merges their results. Place it where parallel branches meet, as any other node there runs when the first one arrives. The branches of a router, switch or filter can meet in any node, since only one is taken.',
    ];

    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'inspect_node_schema';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Get the config schema for a node type, so you know exactly which fields to set in a node's 'config'. For flow-logic nodes it also explains how to wire them (how_to_wire). Takes the 'type' from list_available_nodes.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->answer(function () use ($request): string {
            $type = $this->stringArgument($request, 'type');
            $node = resolve(NodeRegistry::class)->descriptor($type);

            if (! $node instanceof NodeDescriptor) {
                return "No node found with type [{$type}]. Use list_available_nodes to see valid types.";
            }

            return $this->json(array_filter([
                'type' => $node->type,
                'name' => $node->name,
                'description' => $node->description,
                'category' => $node->category,
                'config_schema' => $node->configSchema,
                'output_schema' => $node->outputSchema,
                'needs_connected_account' => $node->requiresConnector,
                'how_to_wire' => self::WIRING[$type] ?? null,
            ], fn (mixed $value): bool => $value !== null));
        });
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['type' => $schema->string()->description('The node type to inspect, e.g. "call_api" or "router".')->required()];
    }
}
