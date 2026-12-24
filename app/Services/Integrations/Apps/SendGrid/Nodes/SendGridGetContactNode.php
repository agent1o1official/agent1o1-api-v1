<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_get_contact', category: 'sendgrid')]
class SendGridGetContactNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Get Contact';
    }

    public function description(): string
    {
        return 'Finds a marketing contact by email. Says whether they exist.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $contact = $this->findContact($context, $config, $this->email($config));

        return $contact === null ? ['found' => false, 'email' => $this->email($config)] : [...$this->shapeContact($contact), 'found' => true];
    }
}
