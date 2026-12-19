<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_fork_repository', category: 'github')]
class GitHubForkRepositoryNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Fork Repository';
    }

    public function description(): string
    {
        return 'Forks a repository to the connected account or an organization.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'organization' => Field::text('Organization', 'Leave empty to fork to your own account.', 'acme'),
                'name' => Field::text('Name of the fork', 'Defaults to the original name.'),
                'default_branch_only' => Field::boolean('Copy only the default branch'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->post($context, "/repos/{$repo}/forks", $config, [
            'organization' => trim(Cast::string($config['organization'] ?? '')) ?: null,
            'name' => trim(Cast::string($config['name'] ?? '')) ?: null,
            'default_branch_only' => ($config['default_branch_only'] ?? false) ? true : null,
        ]);
    }
}
