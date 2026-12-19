<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_get_member', category: 'mailchimp')]
class MailchimpGetMemberNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Get Member';
    }

    public function description(): string
    {
        return 'Gets a person on an audience by email: status, tags, merge fields and engagement.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        return $this->shapeMember(Cast::array($this->mailchimp($context, $config, 'GET', $this->memberPath($config))));
    }
}
