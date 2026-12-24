<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_replicate_campaign', category: 'mailchimp')]
class MailchimpReplicateCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Duplicate Campaign';
    }

    public function description(): string
    {
        return 'Makes a draft copy of a campaign.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
        return $this->shapeCampaign(Cast::array($this->mailchimp($context, $config, 'POST', '/campaigns/'.$this->campaignId($config).'/actions/replicate')));
    }
}
