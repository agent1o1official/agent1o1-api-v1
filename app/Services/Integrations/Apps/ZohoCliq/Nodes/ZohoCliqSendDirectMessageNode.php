<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_cliq_send_direct_message', category: 'zoho_cliq')]
class ZohoCliqSendDirectMessageNode extends AbstractZohoCliqNode
{
    public function name(): string
    {
        return 'Zoho Cliq: Send Direct Message';
    }

    public function description(): string
    {
        return 'Sends a private message to a person by their email address.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@acme.com'),
                'text' => Field::textarea('Message'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $email = strtolower(trim(Cast::string($config['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException($email === '' ? 'The email address is required.' : "\"{$email}\" is not an email address.");
        }

        $sent = $this->cliq($context, $config, 'POST', '/buddies/'.rawurlencode($email).'/message', [], ['text' => $this->requiredString($config, 'text', 'The message')]);

        return ['sent' => true, 'email' => $email, 'id' => isset($sent['message_id']) ? Cast::string($sent['message_id']) : (isset($sent['id']) ? Cast::string($sent['id']) : null)];
    }
}
