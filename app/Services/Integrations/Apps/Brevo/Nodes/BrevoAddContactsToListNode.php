<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_add_contacts_to_list', category: 'brevo')]
class BrevoAddContactsToListNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Add Contacts to List';
    }

    public function description(): string
    {
        return 'Puts up to 150 existing contacts on a list by email.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'emails'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->listField(),
                'emails' => Field::list('Emails', 'Up to 150.', 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->numericId($config, 'list_id', 'The list');
        $emails = $this->emailList($config);

        $result = (array) $this->brevo($context, $config, 'POST', "/contacts/lists/{$list}/contacts/add", ['emails' => $emails]);

        return ['added' => count((array) (data_get($result, 'contacts.success') ?? $emails)), 'failed' => array_values((array) (data_get($result, 'contacts.failure') ?? [])), 'list_id' => $list];
    }
}
