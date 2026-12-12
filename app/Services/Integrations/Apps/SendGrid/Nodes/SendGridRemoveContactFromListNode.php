<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_remove_contact_from_list', category: 'sendgrid')]
class SendGridRemoveContactFromListNode extends AbstractSendGridNode
{
    public function name(): string
    {
        return 'SendGrid: Remove Contact from List';
    }

    public function description(): string
    {
        return 'Takes a contact off a marketing list. They stay in SendGrid.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->identifier($config, 'list_id', 'The list');
        $email = $this->email($config);
        $contact = $this->findContact($context, $config, $email);

        if ($contact === null || ! isset($contact['id'])) {
            return ['removed' => false, 'found' => false, 'email' => $email];
        }

        $this->sendgrid($context, $config, 'DELETE', '/marketing/lists/'.rawurlencode($id).'/contacts', query: ['contact_ids' => $contact['id']]);

        return ['removed' => true, 'found' => true, 'email' => $email, 'list_id' => $id];
    }
}
