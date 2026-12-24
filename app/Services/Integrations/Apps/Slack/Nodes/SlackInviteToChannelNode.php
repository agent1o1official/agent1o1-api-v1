<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_invite_to_channel', category: 'slack')]
class SlackInviteToChannelNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Invite to Channel';
    }

    public function description(): string
    {
        return 'Invites one or more users to a Slack channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'users'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => Field::dynamic('Channel', 'slack.channels', 'The channel to use. Pick one, or enter a channel ID.', 'C0123456789'),
                'users' => Field::dynamic('Users', 'slack.users', 'The people to invite.', 'U0123456789', multiple: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'conversations.invite', $config, [
            'channel' => $config['channel'],
            'users' => $config['users'],
        ]);
    }
}
