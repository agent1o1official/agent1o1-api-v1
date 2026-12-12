<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_merge_pull_request', category: 'github')]
class GitHubMergePullRequestNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Merge Pull Request';
    }

    public function description(): string
    {
        return 'Merges a pull request.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'pull_number'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'pull_number' => Field::integer('Pull request number', 'The number after # in the pull request\'s link.', null, 1),
                'merge_method' => Field::select('How to merge', ['merge' => 'Merge commit', 'squash' => 'Squash and merge', 'rebase' => 'Rebase and merge'], null, 'merge'),
                'commit_title' => Field::advanced(Field::text('Commit title', 'Leave empty for GitHub\'s default.')),
                'commit_message' => Field::advanced(Field::textarea('Commit message', 'Leave empty for GitHub\'s default.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->put($context, "/repos/{$repo}/pulls/".Cast::string($config['pull_number']).'/merge', $config, [
            'merge_method' => $config['merge_method'] ?? 'merge',
            'commit_title' => trim(Cast::string($config['commit_title'] ?? '')) ?: null,
            'commit_message' => trim(Cast::string($config['commit_message'] ?? '')) ?: null,
        ]);
    }
}
