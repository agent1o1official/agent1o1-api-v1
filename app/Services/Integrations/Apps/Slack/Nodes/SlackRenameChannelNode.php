<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_rename_channel', category: 'slack')]
class SlackRenameChannelNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Rename Channel';
    }

    public function description(): string
    {
        return 'Changes a channel\'s name.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'Pick a channel, or enter a channel ID.', 'C0123456789'),
                'name' => Field::text('New name', 'Lowercase letters, numbers, hyphens and underscores, up to 80 characters.', 'project-launch'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'conversations.rename', $config, ['channel' => $config['channel'], 'name' => $config['name']]);
    }
}
