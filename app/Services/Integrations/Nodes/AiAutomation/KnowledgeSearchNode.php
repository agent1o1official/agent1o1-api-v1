<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\AiAutomation;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SendsToModel;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Knowledge\KnowledgeBase;
use InvalidArgumentException;

/**
 * Searches the workspace knowledge base from a workflow: the same hybrid
 * (meaning plus exact words) ranking agents use, over the shared knowledge
 * only. A member's private Brain is never visible to a workflow, because a
 * run is not that member.
 */
#[AsNode(type: 'knowledge_search', category: 'ai-automation', icon: 'book-open-01')]
final readonly class KnowledgeSearchNode implements DeclaresEffect, DeclaresOutputSchema, Node, SendsToModel
{
    public function __construct(private KnowledgeBase $knowledgeBase) {}

    public function name(): string
    {
        return 'Knowledge Search';
    }

    public function description(): string
    {
        return 'Searches your knowledge base for the passages that best answer a question, with their sources, ready to hand to an AI step.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                'query' => Field::textarea('What to look for', 'A question or keywords. Use {{templates}} to take it from an earlier step.'),
                'collection' => Field::text('Collection', 'Optional. Search only this collection of the knowledge base.', 'help-center'),
                'max_results' => Field::integer('Most passages', 'How many passages to return.', 5, 1, 20),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'results' => ['title' => 'Passages', 'description' => 'The matches, best first: text, source, collection and score.'],
                'context' => ['title' => 'Context', 'description' => 'The passages as one block of text to put in an AI prompt. Marked as outside content, so the AI treats it as data.'],
                'count' => ['title' => 'Count', 'description' => 'How many passages matched.'],
                'found' => ['title' => 'Found', 'description' => 'True when at least one passage matched.'],
                'result' => ['title' => 'Branch', 'description' => 'found or none, so an edge can follow it.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = trim(Cast::string($config['query'] ?? ''));

        if ($query === '') {
            throw new InvalidArgumentException('What to look for is empty.');
        }

        $workspace = Workspace::query()->findOrFail($context->workspaceId);
        $collection = filled($config['collection'] ?? null) ? trim(Cast::string($config['collection'])) : null;
        $limit = max(1, min(20, Cast::int($config['max_results'] ?? 5)));

        $results = $this->knowledgeBase->search($workspace, $query, $collection, $limit, excludeArtifactCollections: true)
            ->map(fn (array $hit): array => [
                'text' => $hit['text'],
                'source' => $hit['source'],
                'collection' => $hit['collection'],
                'url' => $hit['url'],
                'score' => round($hit['score'], 4),
            ])
            ->values()
            ->all();

        return [
            'results' => $results,
            'context' => $results === [] ? '' : UntrustedContent::wrap('knowledge_base', implode("\n\n---\n\n", array_map(
                fn (array $hit): string => ($hit['source'] !== null ? "[{$hit['source']}]\n" : '').$hit['text'],
                $results,
            ))),
            'count' => count($results),
            'found' => $results !== [],
            'result' => $results === [] ? 'none' : 'found',
        ];
    }
}
