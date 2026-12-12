<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_delete_campaign', category: 'mailchimp')]
class MailchimpDeleteCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Delete Campaign';
    }

    public function description(): string
    {
        return 'Deletes a campaign (a sent one keeps its reports in Mailchimp only until deleted).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => $this->campaignField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->campaignId($config);

        $this->mailchimp($context, $config, 'DELETE', "/campaigns/{$id}");

        return ['deleted' => true, 'campaign_id' => $id];
    }
}
