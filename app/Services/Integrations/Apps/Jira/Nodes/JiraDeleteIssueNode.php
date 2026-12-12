<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_delete_issue', category: 'jira')]
class JiraDeleteIssueNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Delete Issue';
    }

    public function description(): string
    {
        return 'Deletes an issue for good.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'delete_subtasks' => Field::boolean('Delete its sub-tasks too', 'Jira refuses to delete an issue that has sub-tasks unless this is on.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->issueKey($config);

        $this->request($context, $config, 'DELETE', '/issue/'.rawurlencode($key), ['deleteSubtasks' => ($config['delete_subtasks'] ?? false) === true ? 'true' : 'false']);

        return ['deleted' => true, 'key' => $key];
    }
}
