<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/** Waits for every incoming branch to settle, then hands on what the branches that ran produced. */
#[AsNode(type: 'join_paths', category: 'flow-logic', icon: 'git-merge')]
final class JoinPathsNode extends EngineNode implements DeclaresOutputSchema
{
    /** Get the node's name. */
    public function name(): string
    {
        return 'Merge Results';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Waits for every incoming branch to settle, then hands on what the branches that ran produced, so the next step can use them together.';
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'combine' => Field::select('Hand on', ['by_step' => 'Each branch’s result, by step name', 'list' => 'The results as a list', 'none' => 'Nothing: just wait'], 'By step name gives {{ nodes.merge.results.fetch_a.field }}; a list gives {{ nodes.merge.results }} in the order the branches are connected.', 'by_step'),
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
            'results' => ['title' => 'Results', 'description' => 'What the branches that ran produced: an object keyed by step name, or a list.'],
            'count' => ['title' => 'Count', 'description' => 'How many branches ran and completed.'],
            'arrived' => ['title' => 'Arrived', 'description' => 'The steps whose branch ran and completed.'],
            'skipped' => ['title' => 'Skipped', 'description' => 'The steps whose branch was not taken.'],
            'failed' => ['title' => 'Failed', 'description' => 'The steps that failed while the run carried on.'],
            'omitted' => ['title' => 'Left out', 'description' => 'Steps whose result was too large to include. Read them from the step itself.'],
        ]];
    }
}
