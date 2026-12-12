<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_send_campaign', category: 'mailchimp')]
class MailchimpSendCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Send Campaign';
    }

    public function description(): string
    {
        return 'Sends a draft campaign to its audience now. This emails real people and can\'t be undone.';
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
                'campaign_id' => $this->campaignField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->campaignId($config);

        $this->mailchimp($context, $config, 'POST', "/campaigns/{$id}/actions/send");

        return ['sent' => true, 'campaign_id' => $id];
    }
}
