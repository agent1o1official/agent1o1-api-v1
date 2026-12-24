<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCampaigns\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_campaigns_send_campaign', category: 'zoho_campaigns')]
class ZohoCampaignsSendCampaignNode extends AbstractZohoCampaignsNode
{
    public function name(): string
    {
        return 'Zoho Campaigns: Send Campaign';
    }

    public function description(): string
    {
        return 'Sends a campaign that is ready (a draft with its content and list set up in Zoho Campaigns).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_key'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_key' => Field::text('Campaign key', 'From List Campaigns, or the campaign address.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->key($config, 'campaign_key', 'The campaign');

        $this->campaigns($context, $config, 'POST', 'sendcampaign', ['campaignkey' => $key]);

        return ['sent' => true, 'campaign_key' => $key];
    }
}
