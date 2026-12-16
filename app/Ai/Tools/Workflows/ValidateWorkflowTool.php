<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Check the draft for what would stop it being published. */
final class ValidateWorkflowTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'validate_workflow';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Check the current draft for problems that would stop it being published: cycles, unreachable nodes, dangling edges, and missing or mistyped config. Call this before telling the user the workflow is ready.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $graph = $this->session->currentGraph();
        $issues = resolve(GraphValidator::class)->issues($graph['nodes'], $graph['edges'], $this->session->workspace_id, $this->session->workflow_id);

        return $issues === [] ? 'The draft is valid and can be published.' : $this->json(['valid' => false, 'issues' => GraphValidator::texts($issues)]);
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
