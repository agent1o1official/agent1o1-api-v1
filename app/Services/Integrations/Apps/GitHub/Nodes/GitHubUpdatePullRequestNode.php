<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'github_update_pull_request', category: 'github')]
class GitHubUpdatePullRequestNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Update Pull Request';
    }

    public function description(): string
    {
        return 'Edits a pull request: its title, text, state or base branch. Fields you leave empty stay as they are.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
                'title' => Field::text('Title', 'Leave empty to keep it.'),
                'body' => Field::textarea('Description', 'Markdown supported. Leave empty to keep it.'),
                'state' => Field::select('State', ['open' => 'Open', 'closed' => 'Closed'], 'Leave empty to keep it.'),
                'base' => Field::dynamic('Base branch', 'github.branches', 'Leave empty to keep it.', dependsOn: ['repo']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $repo = $this->repo($config);

        $changes = array_filter([
            'title' => trim(Cast::string($config['title'] ?? '')) ?: null,
            'body' => trim(Cast::string($config['body'] ?? '')) ?: null,
            'state' => trim(Cast::string($config['state'] ?? '')) ?: null,
            'base' => trim(Cast::string($config['base'] ?? '')) ?: null,
        ], fn (?string $value): bool => $value !== null);

        if ($changes === []) {
            throw new InvalidArgumentException('GitHub: choose at least one field to change.');
        }

        return $this->patch($context, "/repos/{$repo}/pulls/".Cast::string($config['pull_number']), $config, $changes);
    }
}
