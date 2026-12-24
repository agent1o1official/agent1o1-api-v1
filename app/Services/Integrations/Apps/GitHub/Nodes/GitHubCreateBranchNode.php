<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_create_branch', category: 'github')]
class GitHubCreateBranchNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Create Branch';
    }

    public function description(): string
    {
        return 'Creates a branch from another branch.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'name' => Field::text('New branch name', null, 'feature/login'),
                'from' => Field::dynamic('Create from', 'github.branches', 'Defaults to the default branch.', dependsOn: ['repo']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $from = trim(Cast::string($config['from'] ?? '')) ?: Cast::string(data_get($this->get($context, "/repos/{$repo}", $config), 'default_branch'));
        $base = $this->get($context, "/repos/{$repo}/git/ref/heads/".$this->segment(Cast::string($from)), $config);

        $ref = $this->post($context, "/repos/{$repo}/git/refs", $config, [
            'ref' => 'refs/heads/'.trim(Cast::string($config['name'])),
            'sha' => data_get($base, 'object.sha'),
        ]);

        return ['name' => trim(Cast::string(data_get($config, 'name'))), 'sha' => data_get($ref, 'object.sha') ?? data_get($base, 'object.sha'), 'from' => $from];
    }
}
