<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_delete_contact', category: 'sendgrid')]
class SendGridDeleteContactNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Delete Contact';
    }

    public function description(): string
    {
        return 'Deletes a marketing contact by email. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $email = $this->email($config);
        $contact = $this->findContact($context, $config, $email);

        if ($contact === null || ! isset($contact['id'])) {
            return ['deleted' => false, 'found' => false, 'email' => $email];
        }

        $result = (array) $this->sendgrid($context, $config, 'DELETE', '/marketing/contacts', query: ['ids' => $contact['id']]);

        return ['deleted' => true, 'found' => true, 'email' => $email, 'job_id' => $result['job_id'] ?? null];
    }
}
