<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'google_youtube_update_playlist', category: 'google_youtube')]
class YouTubeUpdatePlaylistNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Update Playlist';
    }

    public function description(): string
    {
        return "Changes a playlist's title, description or visibility. Anything left empty stays as it is.";
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['playlist_id'],
            'properties' => [
                ...$this->credentialFields(),
                'playlist_id' => Field::dynamic('Playlist', 'google_youtube.playlists', 'Pick one of your playlists, or map a playlist ID from an earlier step.', 'PLxxxxxxxxxxxxxxxx'),
                'title' => Field::text('New title'),
                'description' => Field::textarea('New description'),
                'privacy' => $this->privacyField(null, 'Leave empty to keep the current visibility.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = trim(Cast::string($config['playlist_id']));

        $existing = data_get($this->get($context, '/playlists', $config, ['part' => 'snippet,status', 'id' => $id]), 'items.0');

        if (! is_array($existing)) {
            throw new RuntimeException("YouTube: no playlist found with the ID \"{$id}\".");
        }

        $title = trim(Cast::string($config['title'] ?? ''));
        $description = trim(Cast::string($config['description'] ?? ''));
        $privacy = trim(Cast::string($config['privacy'] ?? ''));

        $response = $this->put($context, '/playlists?part=snippet,status', $config, [
            'id' => $id,
            'snippet' => [
                'title' => $title !== '' ? $title : (data_get($existing, 'snippet.title') ?? ''),
                'description' => $description !== '' ? $description : (data_get($existing, 'snippet.description') ?? ''),
            ],
            'status' => ['privacyStatus' => $privacy !== '' ? $privacy : (data_get($existing, 'status.privacyStatus') ?? 'private')],
        ]);

        return $this->playlist($response);
    }
}
