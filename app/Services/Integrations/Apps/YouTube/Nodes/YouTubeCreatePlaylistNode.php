<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_create_playlist', category: 'google_youtube')]
class YouTubeCreatePlaylistNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Create Playlist';
    }

    public function description(): string
    {
        return "Creates a playlist on the connected account's channel.";
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', null, 'Launch videos'),
                'description' => Field::textarea('Description'),
                'privacy' => $this->privacyField('private'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->post($context, '/playlists?part=snippet,status', $config, [
            'snippet' => array_filter([
                'title' => $config['title'],
                'description' => trim(Cast::string($config['description'] ?? '')) ?: null,
            ]),
            'status' => ['privacyStatus' => $config['privacy'] ?? 'private'],
        ]);

        return $this->playlist($response);
    }
}
