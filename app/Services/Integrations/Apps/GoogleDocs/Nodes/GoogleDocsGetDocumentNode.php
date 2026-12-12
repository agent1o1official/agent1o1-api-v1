<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDocs\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_docs_get_document', category: 'google_docs')]
class GoogleDocsGetDocumentNode extends AbstractGoogleDocsNode
{
    public function name(): string
    {
        return 'Google Docs: Get Document';
    }

    public function description(): string
    {
        return 'Fetches the contents of a Google Doc.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['document_id'],
            'properties' => [
                ...$this->credentialFields(),
                'document_id' => Field::dynamic('Document', 'google_docs.documents', 'Pick a document, or enter its ID from the URL.', '1AbCdEfGhIjKlMnOp'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, '/documents/'.Cast::string($config['document_id']), $config);
    }
}
