<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_list_unsubscribes', category: 'sendgrid')]
class SendGridListUnsubscribesNode extends AbstractSendGridSuppressionNode
{
    public function name(): string
    {
        return 'SendGrid: List Global Unsubscribes';
    }

    public function description(): string
    {
        return 'Lists the addresses that unsubscribed from all your email, newest first. As a trigger it starts the flow for each new one. Checks every few minutes.';
    }

    protected function group(): string
    {
        return 'unsubscribes';
    }

    protected function resultKey(): string
    {
        return 'unsubscribes';
    }

    public function triggerName(): string
    {
        return 'SendGrid: New unsubscribe';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone unsubscribes from all your email. Checks every few minutes.';
    }
}
