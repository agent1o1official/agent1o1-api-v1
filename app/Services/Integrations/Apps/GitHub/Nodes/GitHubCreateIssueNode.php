<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_issue', category: 'github')]
class GitHubCreateIssueNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Issue';
    }

    public function description(): string
    {
        return 'Creates a new issue in a repository.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'title' => Field::text('Title'),
                'body' => Field::textarea('Description', 'Markdown supported.'),
                'labels' => Field::dynamic('Labels', 'github.labels', dependsOn: ['repo'], multiple: true, type: 'array'),
                'assignees' => Field::dynamic('Assignees', 'github.assignees', dependsOn: ['repo'], multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $data = $this->post($context, "/repos/{$this->repo($config)}/issues", $config, [
            'title' => $config['title'],
            'body' => $config['body'] ?? '',
            'labels' => $config['labels'] ?? [],
            'assignees' => $config['assignees'] ?? [],
        ]);

        return [
            'id' => $data['id'] ?? null,
            'number' => $data['number'] ?? null,
            'title' => $data['title'] ?? null,
            'url' => $data['html_url'] ?? null,
        ];
    }
}
