<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_delete_project', category: 'jira')]
class JiraDeleteProjectNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Delete Project';
    }

    public function description(): string
    {
        return 'Deletes a project and its issues. With "Keep in the trash" it can be restored for a while.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'project' => Field::dynamic('Project', 'jira.projects', 'Pick a project, or give its key, e.g. APP.', 'APP'),
                'enable_undo' => Field::boolean('Keep in the trash', 'Lets the project be restored from Jira\'s trash. Turn off to delete it for good.', true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->projectKey($config);

        $this->request($context, $config, 'DELETE', '/project/'.rawurlencode($key), ['enableUndo' => ($config['enable_undo'] ?? true) === false ? 'false' : 'true']);

        return ['deleted' => true, 'key' => $key];
    }
}
