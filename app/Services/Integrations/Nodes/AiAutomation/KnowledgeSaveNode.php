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
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Knowledge\KnowledgeBase;
use InvalidArgumentException;

/**
 * Adds text to the shared knowledge base, so a workflow can feed it: save
 * every solved ticket, every meeting summary, every published page. Saving
 * under a source that already exists replaces it instead of piling up
 * copies.
 */
#[AsNode(type: 'knowledge_save', category: 'ai-automation', icon: 'bookmark-add-01')]
final readonly class KnowledgeSaveNode implements DeclaresEffect, DeclaresOutputSchema, Node, SendsToModel
{
    public function __construct(private KnowledgeBase $knowledgeBase) {}

    public function name(): string
    {
        return 'Knowledge Save';
    }

    public function description(): string
    {
        return 'Adds text to your knowledge base so agents and Knowledge Search can find it. Saving the same source again replaces it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['text', 'source'],
            'properties' => [
                'text' => Field::textarea('Text to save', 'The document, answer or notes. Use {{templates}} to take it from an earlier step.'),
                'source' => Field::text('Name', 'What this is called, e.g. a title or ticket number. Saving the same name again replaces the earlier version.', 'Refund policy'),
                'collection' => Field::text('Collection', 'Group it with related documents.', 'workflows'),
                'replace' => Field::advanced(Field::boolean('Replace an earlier version', 'Swap the text previously saved under this name instead of adding to it.', true)),
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'source' => ['title' => 'Name', 'description' => 'The name it was saved under.'],
                'collection' => ['title' => 'Collection', 'description' => 'The collection it was saved in.'],
                'chunks' => ['title' => 'Passages', 'description' => 'How many searchable passages it was split into.'],
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $text = trim(Cast::string($config['text'] ?? ''));
        $source = trim(Cast::string($config['source'] ?? ''));

        if ($text === '' || $source === '') {
            throw new InvalidArgumentException('Both the text and its name are needed to save to the knowledge base.');
        }

        $collection = filled($config['collection'] ?? null) ? trim(Cast::string($config['collection'])) : 'workflows';

        $chunks = $this->knowledgeBase->ingest(
            Workspace::query()->findOrFail($context->workspaceId),
            $text,
            $source,
            $collection,
            ['saved_by' => 'workflow', 'run_id' => $context->runId],
            replaceSource: (bool) ($config['replace'] ?? true),
        );

        return ['source' => $source, 'collection' => $collection, 'chunks' => $chunks->count()];
    }
}
