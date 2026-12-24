<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_list_playlists', category: 'google_youtube')]
class YouTubeListPlaylistsNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: List Playlists';
    }

    public function description(): string
    {
        return 'Lists your playlists, or the public playlists of any channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => Field::text('Channel ID', 'A channel ID such as UCxxxxxxxxxxxxxxxxxxxxxx. Leave empty for the connected account\'s own playlists.'),
                'max_results' => Field::integer('Max results', null, 25, 1, 50),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channelId = trim(Cast::string($config['channel_id'] ?? ''));

        $response = $this->get($context, '/playlists', $config, [
            'part' => 'snippet,contentDetails,status',
            'mine' => $channelId === '' ? 'true' : null,
            'channelId' => $channelId !== '' ? $channelId : null,
            'maxResults' => $config['max_results'] ?? 25,
        ]);

        return ['playlists' => array_map(fn (array $item): array => $this->playlist(Cast::array($item)), Cast::rows($response['items'] ?? []))];
    }
}
