<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_campaign_clicks', category: 'mailchimp')]
class MailchimpListCampaignClicksNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: List Campaign Links';
    }

    public function description(): string
    {
        return 'Lists the links of a sent campaign with how often each was clicked.';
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
                'campaign_id' => $this->campaignField('A sent campaign.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $urls = $this->listAll($context, $config, '/reports/'.$this->campaignId($config).'/click-details', 'urls_clicked', [], 1000);

        return ['links' => array_map(fn (array $link): array => ['url' => $link['url'] ?? null, 'total_clicks' => $link['total_clicks'] ?? 0, 'unique_clicks' => $link['unique_clicks'] ?? 0, 'click_percentage' => $link['click_percentage'] ?? null], $urls), 'count' => count($urls)];
    }
}
