<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\SendGrid\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'sendgrid_list_bounces', category: 'sendgrid')]
class SendGridListBouncesNode extends AbstractSendGridSuppressionNode
{
    public function name(): string
    {
        return 'SendGrid: List Bounces';
    }

    public function description(): string
    {
        return 'Lists the addresses that bounced, newest first. As a trigger it starts the flow for each new one. Checks every few minutes.';
    }

    protected function group(): string
    {
        return 'bounces';
    }

    protected function resultKey(): string
    {
        return 'bounces';
    }

    public function triggerName(): string
    {
        return 'SendGrid: New bounce';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when an email to an address bounces. Checks every few minutes.';
    }
}
