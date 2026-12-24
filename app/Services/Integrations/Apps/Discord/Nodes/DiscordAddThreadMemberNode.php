<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_add_thread_member', category: 'discord')]
class DiscordAddThreadMemberNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Add Person to Thread';
    }

    public function description(): string
    {
        return 'Adds a person to a thread.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField('Thread', 'The thread\'s id.'),
                'user_id' => Field::text('Person', 'Their id.', '123456789012345678'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $thread = $this->id($config, 'channel_id', 'The thread');
        $user = $this->id($config, 'user_id', 'The person');

        $this->discord($context, $config, 'PUT', "/channels/{$thread}/thread-members/{$user}");

        return ['added' => true, 'thread_id' => $thread, 'user_id' => $user];
    }
}
