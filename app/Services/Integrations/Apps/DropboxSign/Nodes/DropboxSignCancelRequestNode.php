<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DropboxSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'dropbox_sign_cancel_request', category: 'dropbox_sign')]
class DropboxSignCancelRequestNode extends AbstractDropboxSignNode
{
    public function name(): string
    {
        return 'Dropbox Sign: Cancel Request';
    }

    public function description(): string
    {
        return 'Cancels a document that has been sent but not fully signed. A completed request cannot be cancelled.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['signature_request_id'],
            'properties' => [
                ...$this->credentialFields(),
                'signature_request_id' => Field::text('Request ID', null, 'fa5c8a0b0f492d768749333ad6fcc214c111e967'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requestId($config);
        $this->call($context, $config, 'POST', self::API_URL."/signature_request/cancel/{$id}", []);

        return ['signature_request_id' => $id, 'cancelled' => true];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'signature_request_id' => ['title' => 'Request ID', 'description' => 'The request cancelled.'],
                'cancelled' => ['title' => 'Cancelled', 'description' => 'True when it was cancelled.'],
            ],
        ];
    }
}
