<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_delete_ticket', category: 'zoho_desk')]
class ZohoDeskDeleteTicketNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Move Ticket to Trash';
    }

    public function description(): string
    {
        return 'Moves a ticket to the trash, where Zoho Desk keeps it for 30 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->desk($context, $config, 'POST', '/tickets/moveToTrash', [], ['ticketIds' => [$id]]);

        return ['trashed' => true, 'id' => $id];
    }
}
