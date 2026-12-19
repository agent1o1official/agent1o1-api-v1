<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_unschedule_campaign', category: 'mailchimp')]
class MailchimpUnscheduleCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Unschedule Campaign';
    }

    public function description(): string
    {
        return 'Takes a scheduled campaign back to a draft.';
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
        $id = $this->campaignId($config);

        $this->mailchimp($context, $config, 'POST', "/campaigns/{$id}/actions/unschedule");

        return ['unscheduled' => true, 'campaign_id' => $id];
    }
}
