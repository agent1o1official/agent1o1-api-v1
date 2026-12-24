<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_get_channel', category: 'discord')]
class DiscordGetChannelNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Get Channel';
    }

    public function description(): string
    {
        return 'Gets a channel or thread: its name, kind, topic and settings.';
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

        return $this->shapeChannel(Cast::array($this->discord($context, $config, 'GET', "/channels/{$channel}")));
    }
}
