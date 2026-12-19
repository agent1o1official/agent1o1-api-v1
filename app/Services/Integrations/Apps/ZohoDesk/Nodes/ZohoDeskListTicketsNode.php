<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_tickets', category: 'zoho_desk')]
class ZohoDeskListTicketsNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: List Tickets';
    }

    public function description(): string
    {
        return 'Lists tickets, newest first, optionally of one department, status or agent.';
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
                'department_id' => Field::advanced($this->departmentField()),
                'status' => Field::advanced(Field::text('Status', 'e.g. Open, On Hold, Closed. Several can be separated by commas.')),
                'assignee_id' => Field::advanced($this->agentField('Assigned to')),
                'order' => Field::advanced(Field::select('Newest by', ['createdTime' => 'Created', 'modifiedTime' => 'Last changed'], null, 'createdTime')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $order = ($config['order'] ?? 'createdTime') === 'modifiedTime' ? 'modifiedTime' : 'createdTime';
        $tickets = $this->listAll($context, $config, '/tickets', [
            'sortBy' => '-'.$order,
            'departmentId' => $this->optionalId($config, 'department_id', 'The department'),
            'status' => filled($config['status'] ?? null) ? trim(Cast::string($config['status'])) : null,
            'assignee' => $this->optionalId($config, 'assignee_id', 'The agent'),
            'include' => 'contacts,assignee',
        ], $this->limit($config, 50));

        return ['tickets' => array_map($this->shapeTicket(...), $tickets), 'count' => count($tickets)];
    }
}
