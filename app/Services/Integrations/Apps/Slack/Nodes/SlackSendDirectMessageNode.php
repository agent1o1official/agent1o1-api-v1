<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_send_direct_message', category: 'slack')]
class SlackSendDirectMessageNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Send Direct Message';
    }

    public function description(): string
    {
        return 'Sends a private message to one person.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['user', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'user' => Field::dynamic('Person', 'slack.users', 'Pick a person, or enter a Slack user ID.', 'U0123456789'),
                'text' => Field::textarea('Message', 'Supports Slack mrkdwn and {{templates}}.', 'Hi! Your report is ready.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        // A direct message goes to the conversation Slack opens (or reopens) with the person.
        $channel = data_get($this->post($context, 'conversations.open', $config, ['users' => Cast::string(data_get($config, 'user'))]), 'channel.id');

        return $this->post($context, 'chat.postMessage', $config, ['channel' => $channel, 'text' => $config['text']]);
    }
}
