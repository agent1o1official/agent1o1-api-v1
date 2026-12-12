<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_delete_video', category: 'google_youtube')]
class YouTubeDeleteVideoNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Delete Video';
    }

    public function description(): string
    {
        return "Permanently deletes a video from the connected account's channel.";
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['video_id'],
            'properties' => [
                ...$this->credentialFields(),
                'video_id' => Field::text('Video ID or link', 'A video on the connected account\'s channel.', 'dQw4w9WgXcQ'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $videoId = $this->videoIdFromLink(Cast::string($config['video_id']));

        $this->delete($context, '/videos?'.http_build_query(['id' => $videoId]), $config);

        return ['deleted' => true, 'video_id' => $videoId];
    }
}
