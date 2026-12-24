<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'google_youtube_get_channel', category: 'google_youtube')]
class YouTubeGetChannelNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Get Channel';
    }

    public function description(): string
    {
        return 'Reads a channel\'s details and subscriber, video and view counts. Leave it empty for your own channel.';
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
                'channel' => Field::text('Channel ID or @handle', 'Leave empty to use the connected account\'s own channel.', '@YouTubeCreators'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = trim(Cast::string($config['channel'] ?? ''));

        $response = $this->get($context, '/channels', $config, [
            'part' => 'snippet,statistics,contentDetails',
            'mine' => $channel === '' ? 'true' : null,
            'forHandle' => str_starts_with($channel, '@') ? $channel : null,
            'id' => $channel !== '' && ! str_starts_with($channel, '@') ? $channel : null,
        ]);

        $item = data_get($response, 'items.0');

        if (! is_array($item)) {
            throw new RuntimeException('YouTube: no channel found.');
        }

        return array_filter([
            'channel_id' => $item['id'] ?? null,
            'title' => data_get($item, 'snippet.title'),
            'description' => data_get($item, 'snippet.description'),
            'handle' => data_get($item, 'snippet.customUrl'),
            'created_at' => data_get($item, 'snippet.publishedAt'),
            'thumbnail' => data_get($item, 'snippet.thumbnails.high.url'),
            'subscribers' => data_get($item, 'statistics.subscriberCount') !== null ? Cast::int(data_get($item, 'statistics.subscriberCount')) : null,
            'videos' => data_get($item, 'statistics.videoCount') !== null ? Cast::int(data_get($item, 'statistics.videoCount')) : null,
            'views' => data_get($item, 'statistics.viewCount') !== null ? Cast::int(data_get($item, 'statistics.viewCount')) : null,
            'uploads_playlist_id' => data_get($item, 'contentDetails.relatedPlaylists.uploads'),
            'url' => isset($item['id']) ? 'https://www.youtube.com/channel/'.Cast::string($item['id']) : null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
