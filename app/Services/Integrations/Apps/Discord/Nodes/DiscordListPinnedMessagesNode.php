<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_pinned_messages', category: 'discord')]
class DiscordListPinnedMessagesNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Pinned Messages';
    }

    public function description(): string
    {
        return 'Lists the pinned messages of a channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');
        $messages = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/channels/{$channel}/pins"), is_array(...)));

        return ['messages' => array_map(fn (array $message): array => $this->shapeMessage(Cast::array($message)), $messages), 'count' => count($messages), 'channel_id' => $channel];
    }
}
