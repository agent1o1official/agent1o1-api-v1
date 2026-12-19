<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDocs\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_docs_append_text', category: 'google_docs')]
class GoogleDocsAppendTextNode extends AbstractGoogleDocsNode
{
    public function name(): string
    {
        return 'Google Docs: Append Text';
    }

    public function description(): string
    {
        return 'Appends text to the end of a Google Doc.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['document_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'document_id' => Field::dynamic('Document', 'google_docs.documents', 'Pick a document, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
                'text' => Field::textarea('Text', 'Added to the end of the document.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/documents/'.Cast::string($config['document_id']).':batchUpdate', $config, [
            'requests' => [
                [
                    'insertText' => [
                        'endOfSegmentLocation' => ['segmentId' => ''],
                        'text' => $config['text'],
                    ],
                ],
            ],
        ]);
    }
}
