<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Templates\EditorMetadata;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Read the draft as it is now, reloaded so it shows the member's canvas edits. */
final class ReadDraftTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'read_draft';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Read the current draft: every node (key, type, config), every edge (from, to, condition), and which nodes run first. Call this before changing a draft you have not built yourself in this conversation, and after an edit is rejected because the user changed the draft.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $this->session->refresh();
        $graph = $this->session->currentGraph();

        return $this->json([
            'title' => $this->session->title,
            'nodes' => array_map(fn (array $node): array => ['key' => $node['key'], 'type' => $node['type'], 'config' => EditorMetadata::strip($node['config'])], $graph['nodes']),
            'edges' => $graph['edges'],
            'entry_nodes' => GraphValidator::entryKeys(array_column($graph['nodes'], 'key'), GraphValidator::adjacency($graph['edges'])),
        ]);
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
