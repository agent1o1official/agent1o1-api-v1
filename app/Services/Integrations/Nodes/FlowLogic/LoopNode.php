<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Runs a child workflow once per item of a list, a few at a time. */
#[AsNode(type: 'loop', category: 'flow-logic', icon: 'repeat')]
final class LoopNode extends EngineNode implements DeclaresOutputSchema
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Loop';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Runs a child workflow once per item in a list, up to a concurrency limit.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['items_path', 'workflow_id'], 'properties' => [
            'items_path' => Field::text('List to loop over', 'A path to a list in the run, e.g. nodes.fetch.output.rows.', 'nodes.fetch.output.rows'),
            'workflow_id' => Field::dynamic('Workflow to run per item', 'workspace.workflows', allowCustom: false),
            'max_concurrent' => Field::integer('Items at once', 'How many items run in parallel.', 1, 1, 50),
            'on_item_error' => Field::select('If an item fails', ['fail_fast' => 'Stop the loop', 'continue' => 'Skip it and continue', 'collect_errors' => 'Continue and collect errors'], default: 'fail_fast'),
        ]];
    }

    /**
     * Describe what later steps can read.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'results' => ['title' => 'Results', 'description' => 'Each item\'s output, in item order.'],
            'errors' => ['title' => 'Errors', 'description' => 'Each failed item\'s error, by item index.'],
        ]];
    }
}
