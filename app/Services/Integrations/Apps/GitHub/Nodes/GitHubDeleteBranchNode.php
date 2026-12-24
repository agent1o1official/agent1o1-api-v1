<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_delete_branch', category: 'github')]
class GitHubDeleteBranchNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Delete Branch';
    }

    public function description(): string
    {
        return 'Deletes a branch.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'branch'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'branch' => Field::dynamic('Branch', 'github.branches', dependsOn: ['repo']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $this->delete($context, "/repos/{$repo}/git/refs/heads/".$this->segment(Cast::string($config['branch'])), $config);

        return ['deleted' => true, 'branch' => $config['branch']];
    }
}
