<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_remove_contacts_from_list', category: 'brevo')]
class BrevoRemoveContactsFromListNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Remove Contacts from List';
    }

    public function description(): string
    {
        return 'Takes up to 150 contacts off a list by email (they stay in Brevo).';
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

        $this->brevo($context, $config, 'POST', "/contacts/lists/{$list}/contacts/remove", ['emails' => $emails]);

        return ['removed' => count($emails), 'list_id' => $list];
    }
}
