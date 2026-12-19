<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_get_campaign', category: 'brevo')]
class BrevoGetCampaignNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Get Campaign';
    }

    public function description(): string
    {
        return 'Gets one email campaign with its statistics.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => Field::dynamic('Campaign', 'brevo.campaigns', 'Pick a campaign.', 'March news', type: 'integer'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeCampaign(Cast::array($this->brevo($context, $config, 'GET', '/emailCampaigns/'.$this->numericId($config, 'campaign_id', 'The campaign'), query: ['statistics' => 'globalStats'])));
    }
}
