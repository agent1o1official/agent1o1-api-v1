<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_send_ephemeral_message', category: 'slack')]
class SlackSendEphemeralMessageNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Send Message Only One Person Sees';
    }

    public function description(): string
    {
        return 'Posts a message in a channel that only one person can see.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'user', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'user' => Field::dynamic('Person', 'slack.users', 'Pick a person, or enter a Slack user ID.', 'U0123456789'),
                'text' => Field::textarea('Message', 'Supports Slack mrkdwn and {{templates}}.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'chat.postEphemeral', $config, ['channel' => $config['channel'], 'user' => $config['user'], 'text' => $config['text']]);
    }
}
