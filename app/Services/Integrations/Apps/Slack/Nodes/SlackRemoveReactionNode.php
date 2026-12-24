<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_remove_reaction', category: 'slack')]
class SlackRemoveReactionNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Remove Reaction';
    }

    public function description(): string
    {
        return 'Removes an emoji reaction the app added to a message.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'ts', 'emoji'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'ts' => Field::text('Message timestamp', 'The "ts" of the message, such as 1700000000.000100.', '1700000000.000100'),
                'emoji' => Field::text('Emoji', 'The emoji name without colons.', 'white_check_mark'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'reactions.remove', $config, [
            'channel' => $config['channel'],
            'timestamp' => $config['ts'],
            'name' => trim(Cast::string($config['emoji']), ": \t\n\r"),
        ]);
    }
}
