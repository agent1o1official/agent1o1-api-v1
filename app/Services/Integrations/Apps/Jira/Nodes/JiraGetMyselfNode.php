<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_myself', category: 'jira')]
class JiraGetMyselfNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Current User';
    }

    public function description(): string
    {
        return 'Gets the person the Jira account belongs to.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeUser(Cast::array($this->request($context, $config, 'GET', '/myself')));
    }
}
