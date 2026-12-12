<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\DropboxSign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'dropbox_sign_remind', category: 'dropbox_sign')]
class DropboxSignRemindNode extends AbstractDropboxSignNode
{
    public function name(): string
    {
        return 'Dropbox Sign: Remind Signer';
    }

    public function description(): string
    {
        return 'Sends a signer a reminder to sign. Dropbox Sign allows one reminder per signer every so often.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['signature_request_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'signature_request_id' => Field::text('Request ID', null, 'fa5c8a0b0f492d768749333ad6fcc214c111e967'),
                'email' => Field::text('Signer’s email', 'Who to remind. They must be a signer on the request.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requestId($config);
        $email = strtolower(trim(Cast::string($config['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException("“{$email}” is not an email address.");
        }

        $this->call($context, $config, 'POST', self::API_URL."/signature_request/remind/{$id}", ['email_address' => $email]);

        return ['signature_request_id' => $id, 'reminded' => $email];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'signature_request_id' => ['title' => 'Request ID', 'description' => 'The request.'],
                'reminded' => ['title' => 'Reminded', 'description' => 'The email address reminded.'],
            ],
        ];
    }
}
