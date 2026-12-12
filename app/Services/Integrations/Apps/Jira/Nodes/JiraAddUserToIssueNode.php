<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'jira_add_user_to_issue', category: 'jira')]
class JiraAddUserToIssueNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Add User to Issue';
    }

    public function description(): string
    {
        return 'Makes a person the assignee or reporter of an issue, or adds them as a watcher.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue', 'role', 'user'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'role' => Field::select('As', ['assignee' => 'Assignee', 'reporter' => 'Reporter', 'watcher' => 'Watcher'], default: 'assignee'),
                'user' => Field::dynamic('Person', 'jira.users', 'Pick someone, or give an email, name or account id.', 'ada@acme.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->issueKey($config);
        $role = Cast::string($config['role'] ?? 'assignee');
        $account = $this->resolveUser($context, $config, $this->requiredString($config, 'user', 'The person'));

        match ($role) {
            'assignee' => $this->request($context, $config, 'PUT', '/issue/'.rawurlencode($key).'/assignee', [], ['accountId' => $account]),
            'reporter' => $this->request($context, $config, 'PUT', '/issue/'.rawurlencode($key), [], ['fields' => ['reporter' => ['accountId' => $account]]]),
            'watcher' => $this->request($context, $config, 'POST', '/issue/'.rawurlencode($key).'/watchers', [], $account),
            default => throw new InvalidArgumentException("\"{$role}\" is not assignee, reporter or watcher."),
        };

        return ['key' => $key, 'role' => $role, 'account_id' => $account];
    }
}
