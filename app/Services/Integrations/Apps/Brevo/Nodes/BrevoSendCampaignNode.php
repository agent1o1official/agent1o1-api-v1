<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_send_campaign', category: 'brevo')]
class BrevoSendCampaignNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Send Campaign Now';
    }

    public function description(): string
    {
        return 'Sends a draft campaign to its lists now. This emails real people and can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => Field::dynamic('Campaign', 'brevo.campaigns', 'A draft campaign.', 'March news', type: 'integer'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'campaign_id', 'The campaign');

        $this->brevo($context, $config, 'POST', "/emailCampaigns/{$id}/sendNow");

        return ['sent' => true, 'campaign_id' => $id];
    }
}
