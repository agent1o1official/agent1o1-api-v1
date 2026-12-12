<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_create_issue', category: 'linear')]
class LinearCreateIssueNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Create Issue';
    }

    public function description(): string
    {
        return 'Creates an issue in a team, with status, priority, labels, assignee and project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['team', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                'team' => Field::dynamic('Team', 'linear.teams', 'The team to create it in. Pick one, or give its name or key.', 'Engineering'),
                'title' => Field::text('Title'),
                'description' => Field::textarea('Description', 'Markdown is supported.'),
                'state' => Field::dynamic('Status', 'linear.states', 'Defaults to the team\'s first status, e.g. Backlog.', 'Backlog', uses: ['team']),
                'priority' => Field::select('Priority', ['urgent' => 'Urgent', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low', 'none' => 'No priority']),
                'labels' => Field::dynamic('Labels', 'linear.labels', 'Labels to add.', 'Bug', multiple: true, uses: ['team']),
                'assignee' => Field::dynamic('Assignee', 'linear.users', 'Who is responsible. Pick someone, or give a name or email.', 'ada@acme.com'),
                'project' => Field::dynamic('Project', 'linear.projects', 'The project it belongs to.', 'Website relaunch'),
                'parent' => Field::advanced(Field::text('Parent issue', 'Makes this a sub-issue of that issue, e.g. ENG-100.', 'ENG-100')),
                'due_date' => Field::advanced(Field::datetime('Due date')),
                'estimate' => Field::advanced(Field::integer('Estimate', 'Points, as the team\'s estimates are set up.', null, 0, 100)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $teamId = $this->resolveId($context, $config, 'team', $this->requiredString($config, 'team', 'The team'));

        $input = array_filter([
            'teamId' => $teamId,
            'title' => $this->requiredString($config, 'title', 'The title'),
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'stateId' => $this->resolveId($context, $config, 'state', $config['state'] ?? null, $teamId),
            'priority' => $this->priority($config['priority'] ?? null),
            'labelIds' => ($labels = $this->resolveLabelIds($context, $config, $config['labels'] ?? null, $teamId)) === [] ? null : $labels,
            'assigneeId' => $this->resolveId($context, $config, 'user', $config['assignee'] ?? null),
            'projectId' => $this->resolveId($context, $config, 'project', $config['project'] ?? null),
            'parentId' => filled($config['parent'] ?? null) ? $this->issueId($context, $config, $config['parent'], 'The parent issue') : null,
            'dueDate' => $this->date($config['due_date'] ?? null, 'The due date'),
            'estimate' => isset($config['estimate']) && $config['estimate'] !== '' ? Cast::int($config['estimate']) : null,
        ], fn (mixed $value): bool => $value !== null);

        $data = $this->graphql($context, $config, 'mutation($input: IssueCreateInput!) { issueCreate(input: $input) { success issue { '.self::ISSUE_FIELDS.' } } }', ['input' => $input]);
        $this->assertSucceeded($data, 'issueCreate', 'create the issue');

        return $this->shapeIssue(Cast::array(data_get($data, 'issueCreate.issue')));
    }
}
