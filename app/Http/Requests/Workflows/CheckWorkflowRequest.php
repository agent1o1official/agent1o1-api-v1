<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate a check or dry run of a workflow: the unsaved canvas graph when sent, else the saved draft.
 *
 * @phpstan-import-type Graph from Workflow
 */
final class CheckWorkflowRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'graph' => ['nullable', 'array'],
            'graph.nodes' => ['required_with:graph', 'array', 'max:500'],
            'graph.nodes.*.key' => ['required', 'string', 'max:255'],
            'graph.nodes.*.type' => ['required', 'string', 'max:255'],
            'graph.nodes.*.config' => ['nullable', 'array'],
            'graph.edges' => ['nullable', 'array', 'max:2000'],
            'graph.edges.*.from' => ['required', 'string', 'max:255'],
            'graph.edges.*.to' => ['required', 'string', 'max:255'],
            'graph.edges.*.condition' => ['nullable', 'string', 'max:255'],
            'input' => ['nullable', 'array'],
        ];
    }

    /**
     * Get the graph to check: the one sent, or the workflow's draft.
     *
     * @return Graph
     */
    public function graph(Workflow $workflow): array
    {
        if (! $this->filled('graph')) {
            return $workflow->draftGraph();
        }

        $nodes = [];

        foreach (Cast::rows($this->input('graph.nodes')) as $node) {
            $nodes[] = ['key' => Cast::string($node['key'] ?? ''), 'type' => Cast::string($node['type'] ?? ''), 'config' => Cast::array($node['config'] ?? [])];
        }

        $edges = [];

        foreach (Cast::rows($this->input('graph.edges', [])) as $edge) {
            $edges[] = ['from' => Cast::string($edge['from'] ?? ''), 'to' => Cast::string($edge['to'] ?? ''), 'condition' => is_string($edge['condition'] ?? null) ? $edge['condition'] : null];
        }

        return ['nodes' => $nodes, 'edges' => $edges];
    }
}
