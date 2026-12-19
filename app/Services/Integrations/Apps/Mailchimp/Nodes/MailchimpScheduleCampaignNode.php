<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'mailchimp_schedule_campaign', category: 'mailchimp')]
class MailchimpScheduleCampaignNode extends AbstractMailchimpNode
{
    public function name(): string
    {
        return 'Mailchimp: Schedule Campaign';
    }

    public function description(): string
    {
        return 'Schedules a draft campaign to go out at a time on a quarter hour (Mailchimp rounds to :00, :15, :30, :45).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['campaign_id', 'send_at'],
            'properties' => [
                ...$this->credentialFields(),
                'campaign_id' => $this->campaignField(),
                'send_at' => Field::datetime('Send at', 'It must be in the future.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->campaignId($config);
        $at = Date::parse($this->requiredString($config, 'send_at', 'The send time'))->utc();

        if ($at->isPast()) {
            throw new InvalidArgumentException('The send time must be in the future.');
        }

        $this->mailchimp($context, $config, 'POST', "/campaigns/{$id}/actions/schedule", ['schedule_time' => $at->format('Y-m-d\TH:i:sP')]);

        return ['scheduled' => true, 'campaign_id' => $id, 'send_at' => $at->toIso8601String()];
    }
}
