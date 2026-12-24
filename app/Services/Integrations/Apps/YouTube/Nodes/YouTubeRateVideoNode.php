<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_rate_video', category: 'google_youtube')]
class YouTubeRateVideoNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Rate Video';
    }

    public function description(): string
    {
        return 'Likes or dislikes a video as the connected account, or removes the rating.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['video_id', 'rating'],
            'properties' => [
                ...$this->credentialFields(),
                'video_id' => Field::text('Video ID or link', 'The ID from the video\'s link (watch?v=...), or the whole link.', 'dQw4w9WgXcQ'),
                'rating' => Field::select('Rating', ['like' => 'Like', 'dislike' => 'Dislike', 'none' => 'Remove my rating'], null, 'like'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $videoId = $this->videoIdFromLink(Cast::string($config['video_id']));

        $this->post($context, '/videos/rate?'.http_build_query(['id' => $videoId, 'rating' => $config['rating']]), $config);

        return ['video_id' => $videoId, 'rating' => $config['rating']];
    }
}
