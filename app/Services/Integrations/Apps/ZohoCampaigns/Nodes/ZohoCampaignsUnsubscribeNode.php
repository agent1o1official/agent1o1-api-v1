<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCampaigns\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_campaigns_unsubscribe', category: 'zoho_campaigns')]
class ZohoCampaignsUnsubscribeNode extends AbstractZohoCampaignsNode
{
    public function name(): string
    {
        return 'Zoho Campaigns: Unsubscribe';
    }

    public function description(): string
    {
        return 'Unsubscribes a person from a mailing list.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_key', 'email'],
            'properties' => [
                ...$this->credentialFields(),
                'list_key' => $this->listField(),
                'email' => Field::text('Email', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->key($config, 'list_key', 'The mailing list');
        $email = $this->email($config);

        $this->campaigns($context, $config, 'POST', 'json/listunsubscribe', ['listkey' => $list, 'contactinfo' => json_encode(['Contact Email' => $email])]);

        return ['unsubscribed' => true, 'email' => $email, 'list_key' => $list];
    }
}
