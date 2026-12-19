<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_delete_issue_link', category: 'jira')]
class JiraDeleteIssueLinkNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Delete Issue Link';
    }

    public function description(): string
    {
        return 'Removes a link between two issues.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['link_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'link_id' => Field::text('Link id', 'The "id" of a link from Get Issue Links.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'link_id', 'The link id');

        $this->request($context, $config, 'DELETE', '/issueLink/'.rawurlencode($id));

        return ['deleted' => true, 'id' => $id];
    }
}
