<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Connect two steps. */
final class ConnectNodesTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'connect_nodes';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Add an edge from one node to another. Both nodes must already exist. Use 'condition' for branching nodes (e.g. a router's branch value) or \"error\" to handle a failure from the source node. An edge's condition can't be changed in place: to make an existing edge conditional, remove the old one with disconnect_nodes first, otherwise both edges fire.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->attemptEdit(function () use ($request): string {
            $from = $this->stringArgument($request, 'from');
            $to = $this->stringArgument($request, 'to');
            resolve(DraftEditor::class)->connect($this->session, $from, $to, $this->optionalStringArgument($request, 'condition'), $this->editor());

            return "Connected [{$from}] to [{$to}].";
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
            'from' => $schema->string()->description('The key of the source node.')->required(),
            'to' => $schema->string()->description('The key of the target node.')->required(),
            'condition' => $schema->string()->description('Optional branch condition this edge fires on, or "error" to handle a failure.'),
        ];
    }
}
