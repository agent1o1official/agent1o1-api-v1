<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_delete_comment', category: 'github')]
class GitHubDeleteCommentNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Delete Comment';
    }

    public function description(): string
    {
        return 'Deletes a comment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'comment_id'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'comment_id' => Field::integer('Comment ID', 'The "id" of the comment, from List Issue Comments.', null, 1),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->delete($context, "/repos/{$repo}/issues/comments/".Cast::string($config['comment_id']), $config);

        return ['deleted' => true, 'comment_id' => $config['comment_id']];
    }
}
