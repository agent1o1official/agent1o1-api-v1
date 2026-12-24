<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'github_update_issue', category: 'github')]
class GitHubUpdateIssueNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Update Issue';
    }

    public function description(): string
    {
        return 'Edits an issue: its title, text, state, labels or assignees. Fields you leave empty stay as they are.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['repo', 'issue_number'],
            'properties' => [
                ...$this->credentialFields(),
                'repo' => Field::dynamic('Repository', 'github.repos', 'In owner/name form.', 'acme/widgets'),
                'issue_number' => Field::dynamic('Issue or pull request', 'github.issues', dependsOn: ['repo'], type: 'integer'),
                'title' => Field::text('Title', 'Leave empty to keep it.'),
                'body' => Field::textarea('Description', 'Markdown supported. Leave empty to keep it.'),
                'state' => Field::select('State', ['open' => 'Open', 'closed' => 'Closed'], 'Leave empty to keep it.'),
                'state_reason' => Field::advanced(Field::select('Reason for closing', ['completed' => 'Completed', 'not_planned' => 'Not planned', 'reopened' => 'Reopened'])),
                'labels' => Field::dynamic('Labels', 'github.labels', 'Replaces the issue\'s labels. Leave empty to keep them.', dependsOn: ['repo'], multiple: true, type: 'array'),
                'assignees' => Field::dynamic('Assignees', 'github.assignees', 'Replaces the assignees. Leave empty to keep them.', dependsOn: ['repo'], multiple: true, type: 'array'),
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
            'state_reason' => trim(Cast::string($config['state_reason'] ?? '')) ?: null,
            'labels' => array_values(array_filter((array) ($config['labels'] ?? []))) ?: null,
            'assignees' => array_values(array_filter((array) ($config['assignees'] ?? []))) ?: null,
        ], fn (string|array|null $value): bool => $value !== null);

        if ($changes === []) {
            throw new InvalidArgumentException('GitHub: choose at least one field to change.');
        }

        return $this->patch($context, "/repos/{$repo}/issues/".Cast::string($config['issue_number']), $config, $changes);
    }
}
