<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_project', category: 'jira')]
class JiraGetProjectNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Project';
    }

    public function description(): string
    {
        return 'Gets one project, with its lead, type and description.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeProject(Cast::array($this->request($context, $config, 'GET', '/project/'.rawurlencode($this->projectKey($config)), ['expand' => 'description,lead'])));
    }
}
