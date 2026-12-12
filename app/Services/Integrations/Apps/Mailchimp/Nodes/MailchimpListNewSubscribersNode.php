<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_new_subscribers', category: 'mailchimp')]
class MailchimpListNewSubscribersNode extends AbstractMailchimpMemberTriggerNode
{
    public function name(): string
    {
        return 'Mailchimp: List New Subscribers';
    }

    public function description(): string
    {
        return 'Lists the people who subscribed lately, newest first. As a trigger it starts the flow for each new subscriber.';
    }

    protected function status(): ?string
    {
        return 'subscribed';
    }

    protected function changedField(): string
    {
        return 'timestamp_opt';
    }

    public function triggerName(): string
    {
        return 'Mailchimp: New subscriber';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when someone subscribes to a Mailchimp audience.';
    }
}
