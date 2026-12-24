<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_channels', category: 'discord')]
class DiscordListChannelsNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Channels';
    }

    public function description(): string
    {
        return 'Lists the channels of a server, in the order Discord shows them.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
                'channel_type' => Field::select('Kind', ['all' => 'All', 'text' => 'Text', 'voice' => 'Voice', 'category' => 'Categories', 'announcement' => 'Announcement', 'forum' => 'Forum', 'stage' => 'Stage'], null, 'all'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $type = Cast::string($config['channel_type'] ?? 'all');
        $channels = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/guilds/{$guild}/channels"), is_array(...)));

        $channels = array_values(array_filter($channels, fn (array $channel): bool => $type === 'all' || $type === '' || $this->channelTypeName($channel['type'] ?? null) === $type));
        usort($channels, fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));

        return ['channels' => array_map(fn (array $channel): array => $this->shapeChannel(Cast::array([...$channel, 'guild_id' => $guild])), $channels), 'count' => count($channels)];
    }
}
