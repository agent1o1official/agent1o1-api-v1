<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_set_channel_purpose', category: 'slack')]
class SlackSetChannelPurposeNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Set Channel Purpose';
    }

    public function description(): string
    {
        return 'Sets a channel\'s purpose (description).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'purpose'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'purpose' => Field::text('Purpose', 'Up to 250 characters.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'conversations.setPurpose', $config, ['channel' => $config['channel'], 'purpose' => $config['purpose']]);
    }
}
