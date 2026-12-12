<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'google_youtube_get_video', category: 'google_youtube')]
class YouTubeGetVideoNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Get Video';
    }

    public function description(): string
    {
        return 'Reads a video\'s title, length and view, like and comment counts.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['video_id'],
            'properties' => [
                ...$this->credentialFields(),
                'video_id' => Field::text('Video ID or link', 'The ID from the video\'s link (watch?v=...), or the whole link.', 'dQw4w9WgXcQ'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->videoIdFromLink(Cast::string($config['video_id']));

        $response = $this->get($context, '/videos', $config, ['part' => 'snippet,contentDetails,statistics', 'id' => $id]);
        $video = data_get($response, 'items.0');

        if (! is_array($video)) {
            throw new RuntimeException("YouTube: no video found with the ID \"{$id}\".");
        }

        return $this->video(Cast::array($video));
    }
}
