<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_request_reviewers', category: 'github')]
class GitHubRequestReviewersNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Request Reviewers';
    }

    public function description(): string
    {
        return 'Asks people to review a pull request.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'pull_number', 'reviewers'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'pull_number' => Field::integer('Pull request number', 'The number after # in the pull request\'s link.', null, 1),
                'reviewers' => Field::dynamic('Reviewers', 'github.assignees', 'People who can review in this repository.', dependsOn: ['repo'], multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        return $this->post($context, "/repos/{$repo}/pulls/".Cast::string($config['pull_number']).'/requested_reviewers', $config, ['reviewers' => array_values(array_filter((array) $config['reviewers']))]);
    }
}
