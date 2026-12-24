<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_archive_member', category: 'mailchimp')]
class MailchimpArchiveMemberNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Archive Member';
    }

    public function description(): string
    {
        return 'Archives a person: removes them from the audience\'s active list but keeps their history, and they can be added again.';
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
        $this->mailchimp($context, $config, 'DELETE', $this->memberPath($config));

        return ['archived' => true, 'list_id' => $this->listId($config), 'email' => $this->email($config)];
    }
}
