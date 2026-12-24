<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Add a step to the draft. */
final class AddNodeTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'add_node';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Add a new node to the workflow draft. The key must be unique within the draft. Use inspect_node_schema first to know what 'config' fields the chosen type expects.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->attemptEdit(function () use ($request): string {
            $key = $this->stringArgument($request, 'key');
            resolve(DraftEditor::class)->addNode($this->session, $key, $this->stringArgument($request, 'type'), $this->objectArgument($request, 'config_json'), $this->editor());

            return "Added node [{$key}].";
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
            'key' => $schema->string()->description('A unique, short identifier for this node, e.g. "send_email".')->required(),
            'type' => $schema->string()->description('The node type, from list_available_nodes.')->required(),
            'config_json' => $schema->string()->description("The node's config as a JSON object string, matching its config_schema from inspect_node_schema."),
        ];
    }
}
