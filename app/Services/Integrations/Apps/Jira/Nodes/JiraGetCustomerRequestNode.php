<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_customer_request', category: 'jira')]
class JiraGetCustomerRequestNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Customer Request';
    }

    public function description(): string
    {
        return 'Gets one Service Management request by its issue key, with its status and customer portal link.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $request = $this->request($context, $config, 'GET', '/request/'.rawurlencode($this->issueKey($config)), [], null, 'servicedesk');

        return [
            ...$this->shapeRequest(Cast::array($request)),
            'summary' => data_get(collect(Cast::rows(data_get($request, 'requestFieldValues')))->firstWhere('fieldId', 'summary'), 'value'),
        ];
    }
}
