<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Carbon\CarbonImmutable;

#[AsNode(type: 'slack_schedule_message', category: 'slack')]
class SlackScheduleMessageNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Schedule Message';
    }

    public function description(): string
    {
        return 'Posts a message at a later time.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'text', 'post_at'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'text' => Field::textarea('Message', 'Supports Slack mrkdwn and {{templates}}.'),
                'post_at' => Field::datetime('Send at', 'A time in the future, up to 120 days ahead.'),
                'thread_ts' => Field::advanced(Field::text('Reply in thread', 'The parent message timestamp (ts) to reply under.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'chat.scheduleMessage', $config, array_filter([
            'channel' => $config['channel'],
            'text' => $config['text'],
            'post_at' => CarbonImmutable::parse(Cast::string($config['post_at']))->getTimestamp(),
            'thread_ts' => $config['thread_ts'] ?? null,
        ], fn (mixed $value): bool => $value !== null && $value !== ''));
    }
}
