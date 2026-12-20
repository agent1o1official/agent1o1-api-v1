<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_post_comment', category: 'google_youtube')]
class YouTubePostCommentNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Post Comment';
    }

    public function description(): string
    {
        return 'Comments on a video as the connected account.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['video_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'video_id' => Field::text('Video ID or link', 'The ID from the video\'s link (watch?v=...), or the whole link.', 'dQw4w9WgXcQ'),
                'text' => Field::textarea('Comment'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $videoId = $this->videoIdFromLink(Cast::string($config['video_id']));

        $response = $this->post($context, '/commentThreads?part=snippet', $config, [
            'snippet' => [
                'videoId' => $videoId,
                'topLevelComment' => ['snippet' => ['textOriginal' => $config['text']]],
            ],
        ]);

        $comment = (array) (data_get($response, 'snippet.topLevelComment.snippet') ?? []);

        return [
            'comment_id' => $response['id'] ?? null,
            'video_id' => $videoId,
            'text' => $comment['textDisplay'] ?? $config['text'],
            'published_at' => $comment['publishedAt'] ?? null,
        ];
    }
}
