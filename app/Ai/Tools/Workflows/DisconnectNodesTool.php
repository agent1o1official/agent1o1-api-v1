<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Remove connections between two steps. */
final class DisconnectNodesTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'disconnect_nodes';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Remove the edges from one node to another. Without only_condition every edge between them goes; with only_condition: true only the one carrying "condition" (leave condition out for the unconditional edge).';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->attemptEdit(function () use ($request): string {
            $from = $this->stringArgument($request, 'from');
            $to = $this->stringArgument($request, 'to');
            $only = filter_var($request->all()['only_condition'] ?? false, FILTER_VALIDATE_BOOLEAN);
            resolve(DraftEditor::class)->disconnect($this->session, $from, $to, $this->optionalStringArgument($request, 'condition'), $only, $this->editor());

            return "Disconnected [{$from}] from [{$to}].";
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
            'condition' => $schema->string()->description('The condition of the one edge to remove, with only_condition.'),
            'only_condition' => $schema->boolean()->description('Remove only the edge with this condition.'),
        ];
    }
}
