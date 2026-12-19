<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_get_channel_info', category: 'slack')]
class SlackGetChannelInfoNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Get Channel Info';
    }

    public function description(): string
    {
        return 'Reads a channel: its name, topic, purpose and member count.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'conversations.info', $config, ['channel' => $config['channel'], 'include_num_members' => 'true']);
    }
}
