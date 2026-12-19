<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_customer_requests', category: 'jira')]
class JiraListCustomerRequestsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Customer Requests';
    }

    public function description(): string
    {
        return 'Lists Service Management requests, optionally of one service desk or status.';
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

                'service_desk' => Field::dynamic('Service desk', 'jira.service_desks', 'Pick a service desk, or give its id.', '1'),
                'status' => Field::select('Status', ['OPEN_REQUESTS' => 'Open', 'CLOSED_REQUESTS' => 'Closed', 'ALL_REQUESTS' => 'All'], default: 'ALL_REQUESTS'),
                'query' => Field::text('Search', 'Only requests with this text.'),
                'limit' => Field::integer('Max results', null, 25, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $requests = $this->listDeskPages($context, $config, '/request', [
            'serviceDeskId' => filled($config['service_desk'] ?? null) ? Cast::string($config['service_desk']) : null,
            'requestStatus' => Cast::string($config['status'] ?? 'ALL_REQUESTS'),
            'searchTerm' => $config['query'] ?? null,
        ], $this->limit($config, 25, 200));

        return ['requests' => array_map($this->shapeRequest(...), $requests), 'count' => count($requests)];
    }
}
