<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_delete_member', category: 'mailchimp')]
class MailchimpDeleteMemberNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Delete Member Permanently';
    }

    public function description(): string
    {
        return 'Deletes a person and their history for good (for privacy requests). They can\'t be added back.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->mailchimp($context, $config, 'POST', $this->memberPath($config).'/actions/delete-permanent');

        return ['deleted' => true, 'list_id' => $this->listId($config), 'email' => $this->email($config)];
    }
}
