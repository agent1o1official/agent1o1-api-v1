<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_update_comment', category: 'github')]
class GitHubUpdateCommentNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Update Comment';
    }

    public function description(): string
    {
        return 'Edits a comment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'comment_id', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'comment_id' => Field::integer('Comment ID', 'The "id" of the comment, from List Issue Comments.', null, 1),
                'body' => Field::textarea('New text', 'Markdown supported.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->patch($context, "/repos/{$repo}/issues/comments/".Cast::string($config['comment_id']), $config, ['body' => $config['body']]);
    }
}
