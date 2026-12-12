<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_delete_playlist', category: 'google_youtube')]
class YouTubeDeletePlaylistNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Delete Playlist';
    }

    public function description(): string
    {
        return 'Deletes a playlist. The videos in it are not deleted.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['playlist_id'],
            'properties' => [
                ...$this->credentialFields(),
                'playlist_id' => Field::dynamic('Playlist', 'google_youtube.playlists', 'Pick one of your playlists, or map a playlist ID from an earlier step.', 'PLxxxxxxxxxxxxxxxx'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->delete($context, '/playlists?'.http_build_query(['id' => $config['playlist_id']]), $config);

        return ['deleted' => true, 'playlist_id' => $config['playlist_id']];
    }
}
