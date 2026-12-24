<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_update_message', category: 'slack')]
class SlackUpdateMessageNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Update Message';
    }

    public function description(): string
    {
        return 'Edits a message the app posted earlier.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'ts', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'ts' => Field::text('Message timestamp', 'The "ts" of the message, such as 1700000000.000100.', '1700000000.000100'),
                'text' => Field::textarea('New text', 'Replaces the message.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'chat.update', $config, ['channel' => $config['channel'], 'ts' => $config['ts'], 'text' => $config['text']]);
    }
}
