<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_list_new_tickets', category: 'zoho_desk')]
class ZohoDeskListNewTicketsNode extends AbstractZohoDeskTicketTriggerNode
{
    public function name(): string
    {
        return 'Zoho Desk: List New Tickets';
    }

    public function description(): string
    {
        return 'Lists the tickets opened lately, newest first. As a trigger it starts the flow for each one. Instant, with a check every few minutes.';
    }

    protected function stamp(): string
    {
        return 'createdTime';
    }

    public function triggerName(): string
    {
        return 'Zoho Desk: New ticket';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a ticket is opened in Zoho Desk. Instant, with a check every few minutes.';
    }
}
