<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_pull_request', category: 'github')]
class GitHubCreatePullRequestNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Pull Request';
    }

    public function description(): string
    {
        return 'Creates a new pull request in a repository.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'title', 'head', 'base'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'title' => Field::text('Title'),
                'head' => Field::dynamic('From branch', 'github.branches', 'The branch with your changes.', 'feature/my-change', dependsOn: ['repo']),
                'base' => Field::dynamic('Into branch', 'github.branches', 'The branch to merge into.', 'main', dependsOn: ['repo']),
                'body' => Field::textarea('Description', 'Markdown supported.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $data = $this->post($context, "/repos/{$this->repo($config)}/pulls", $config, [
            'title' => $config['title'],
            'head' => $config['head'],
            'base' => $config['base'],
            'body' => $config['body'] ?? '',
        ]);

        return [
            'id' => $data['id'] ?? null,
            'number' => $data['number'] ?? null,
            'title' => $data['title'] ?? null,
            'url' => $data['html_url'] ?? null,
        ];
    }
}
