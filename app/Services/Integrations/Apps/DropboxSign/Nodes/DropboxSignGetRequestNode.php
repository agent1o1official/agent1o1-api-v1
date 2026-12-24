<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DropboxSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'dropbox_sign_get_request', category: 'dropbox_sign')]
class DropboxSignGetRequestNode extends AbstractDropboxSignNode
{
    public function name(): string
    {
        return 'Dropbox Sign: Get Signature Request';
    }

    public function description(): string
    {
        return 'Checks where a document sent for signature stands: its status and whether each signer has signed.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['signature_request_id'],
            'properties' => [
                ...$this->credentialFields(),
                'signature_request_id' => Field::text('Request ID', 'From a send step or List Signature Requests.', 'fa5c8a0b0f492d768749333ad6fcc214c111e967'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requestId($config);
        $request = $this->shapeRequest(Cast::array($this->call($context, $config, 'GET', self::API_URL."/signature_request/{$id}")['signature_request'] ?? []));

        return [...$request, 'result' => $request['status']];
    }

    public function outputSchema(): array
    {
        $schema = parent::outputSchema();
        $properties = Cast::array($schema['properties'] ?? []);
        $properties['result'] = ['title' => 'Branch', 'description' => 'The status, so an edge can follow complete, declined or awaiting_signature.'];
        $schema['properties'] = $properties;

        return $schema;
    }
}
