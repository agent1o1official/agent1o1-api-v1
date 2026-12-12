<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_unsubscribe_member', category: 'mailchimp')]
class MailchimpUnsubscribeMemberNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Unsubscribe Member';
    }

    public function description(): string
    {
        return 'Unsubscribes a person from an audience. They stay on it as unsubscribed, so they can\'t be emailed.';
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
                'list_id' => $this->audienceField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeMember(Cast::array($this->mailchimp($context, $config, 'PATCH', $this->memberPath($config), ['status' => 'unsubscribed'])));
    }
}
