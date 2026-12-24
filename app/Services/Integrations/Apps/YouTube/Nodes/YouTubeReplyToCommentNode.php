<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_reply_to_comment', category: 'google_youtube')]
class YouTubeReplyToCommentNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Reply to Comment';
    }

    public function description(): string
    {
        return 'Replies to a comment as the connected account.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['comment_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'comment_id' => Field::text('Comment ID', 'The comment to reply to: the comment_id from List Comments or the New comment trigger.', 'Ugxxxxxxxxxxxxxxxxxxxxxxxxxx'),
                'text' => Field::textarea('Reply'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->post($context, '/comments?part=snippet', $config, [
            'snippet' => ['parentId' => $config['comment_id'], 'textOriginal' => $config['text']],
        ]);

        return [
            'reply_id' => $response['id'] ?? null,
            'comment_id' => $config['comment_id'],
            'text' => data_get($response, 'snippet.textDisplay') ?? data_get($config, 'text'),
            'published_at' => data_get($response, 'snippet.publishedAt'),
        ];
    }
}
