<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_get_thread_replies', category: 'slack')]
class SlackGetThreadRepliesNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Get Thread Replies';
    }

    public function description(): string
    {
        return 'Reads a message and the replies under it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'thread_ts'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'thread_ts' => Field::text('Thread timestamp', 'The "ts" of the message that started the thread.', '1700000000.000100'),
                'limit' => Field::integer('Limit', 'Maximum messages to return.', 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'conversations.replies', $config, [
            'channel' => $config['channel'],
            'ts' => $config['thread_ts'],
            'limit' => $config['limit'] ?? 100,
        ]);
    }
}
