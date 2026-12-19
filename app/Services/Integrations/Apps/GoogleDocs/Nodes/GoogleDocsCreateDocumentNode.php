<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDocs\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_docs_create_document', category: 'google_docs')]
class GoogleDocsCreateDocumentNode extends AbstractGoogleDocsNode
{
    public function name(): string
    {
        return 'Google Docs: Create Document';
    }

    public function description(): string
    {
        return 'Creates a new Google Doc.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', null, 'Meeting notes'),
                'content' => Field::textarea('Content', 'Text the new document starts with. Leave empty for a blank document.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $document = $this->post($context, '/documents', $config, [
            'title' => $config['title'],
        ]);

        $content = Cast::string($config['content'] ?? '');

        if ($content !== '') {
            $this->post($context, '/documents/'.rawurlencode(Cast::string($document['documentId'])).':batchUpdate', $config, [
                'requests' => [['insertText' => ['location' => ['index' => 1], 'text' => $content]]],
            ]);
        }

        return $document;
    }
}
