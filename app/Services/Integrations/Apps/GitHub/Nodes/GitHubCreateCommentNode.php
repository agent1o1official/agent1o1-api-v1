<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_comment', category: 'github')]
class GitHubCreateCommentNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to an issue or pull request.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'issue_number', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'issue_number' => Field::dynamic('Issue or pull request', 'github.issues', dependsOn: ['repo'], type: 'integer'),
                'body' => Field::textarea('Comment', 'Markdown supported.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $data = $this->post($context, "/repos/{$this->repo($config)}/issues/".Cast::string($config['issue_number']).'/comments', $config, [
            'body' => $config['body'],
        ]);

        return [
            'id' => $data['id'] ?? null,
            'url' => $data['html_url'] ?? null,
        ];
    }
}
