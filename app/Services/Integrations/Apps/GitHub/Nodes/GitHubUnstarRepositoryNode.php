<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_unstar_repository', category: 'github')]
class GitHubUnstarRepositoryNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Unstar Repository';
    }

    public function description(): string
    {
        return 'Removes the connected account’s star from a repository.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->delete($context, "/user/starred/{$repo}", $config);

        return ['starred' => false, 'repo' => $repo];
    }
}
