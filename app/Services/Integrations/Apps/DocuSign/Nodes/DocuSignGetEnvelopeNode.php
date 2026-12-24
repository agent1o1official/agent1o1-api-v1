<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DocuSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'docusign_get_envelope', category: 'docusign')]
class DocuSignGetEnvelopeNode extends AbstractDocuSignNode
{
    public function name(): string
    {
        return 'DocuSign: Get Envelope';
    }

    public function description(): string
    {
        return 'Checks where a document sent for signature stands: its status and, for each signer, whether they have signed.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['envelope_id'],
            'properties' => [
                ...$this->accountFields(),
                'envelope_id' => Field::text('Envelope ID', 'From a send step or List Envelopes.', 'a1b2c3d4-0000-0000-0000-000000000000'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->envelopeId($config);
        $envelope = $this->shapeEnvelope($this->call($context, $config, 'GET', $this->root($context, $config)."/envelopes/{$id}", query: ['include' => 'recipients']));

        return [...$envelope, 'result' => $envelope['status'], 'is_complete' => $envelope['status'] === 'completed'];
    }

    public function outputSchema(): array
    {
        $schema = parent::outputSchema();
        $properties = Cast::array($schema['properties'] ?? []);
        $properties['result'] = ['title' => 'Branch', 'description' => 'The status, so an edge can follow completed, declined or voided.'];
        $properties['is_complete'] = ['title' => 'Is complete', 'description' => 'True once every signer has signed.'];
        $properties['completed_at'] = ['title' => 'Completed at', 'description' => 'When the last signer signed.'];
        $schema['properties'] = $properties;

        return $schema;
    }
}
