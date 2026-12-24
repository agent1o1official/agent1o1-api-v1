<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_close_ticket', category: 'zoho_desk')]
class ZohoDeskCloseTicketNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Close Ticket';
    }

    public function description(): string
    {
        return 'Sets a ticket\'s status to Closed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['ticket_id'],
            'properties' => [
                ...$this->credentialFields(),
                'ticket_id' => Field::text('Ticket id', 'An id from a previous step (a long number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'ticket_id', 'The ticket');
        $ticket = $this->desk($context, $config, 'PATCH', "/tickets/{$id}", [], ['status' => 'Closed']);

        return ['closed' => true, 'id' => $id, 'status' => $ticket['status'] ?? 'Closed'];
    }
}
