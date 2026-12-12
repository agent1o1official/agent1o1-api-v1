<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_get_commit', category: 'github')]
class GitHubGetCommitNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Get Commit';
    }

    public function description(): string
    {
        return 'Reads one commit: its message, author and the files it changed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'ref'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'ref' => Field::text('Commit', 'A commit SHA, branch or tag name.', 'main'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->get($context, "/repos/{$repo}/commits/".$this->segment(Cast::string($config['ref'])), $config);
    }
}
