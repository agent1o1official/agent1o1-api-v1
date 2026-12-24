<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\YouTube\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_youtube_delete_comment', category: 'google_youtube')]
class YouTubeDeleteCommentNode extends AbstractYouTubeNode
{
    public function name(): string
    {
        return 'YouTube: Delete Comment';
    }

    public function description(): string
    {
        return 'Deletes a comment or reply written by the connected account, or a comment on one of its videos.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['comment_id'],
            'properties' => [
                ...$this->credentialFields(),
                'comment_id' => Field::text('Comment ID', 'The comment_id from List Comments or the New comment trigger.', 'Ugxxxxxxxxxxxxxxxxxxxxxxxxxx'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->delete($context, '/comments?'.http_build_query(['id' => $config['comment_id']]), $config);

        return ['deleted' => true, 'comment_id' => $config['comment_id']];
    }
}
