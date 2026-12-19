<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Mailchimp\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'mailchimp_list_cleaned_members', category: 'mailchimp')]
class MailchimpListCleanedMembersNode extends AbstractMailchimpMemberTriggerNode
{
    public function name(): string
    {
        return 'Mailchimp: List Cleaned Members';
    }

    public function description(): string
    {
        return 'Lists the people Mailchimp removed after a bounce, newest first. As a trigger it starts the flow for each one.';
    }

    protected function status(): ?string
    {
        return 'cleaned';
    }

    protected function changedField(): string
    {
        return 'last_changed';
    }

    public function triggerName(): string
    {
        return 'Mailchimp: Member cleaned';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when Mailchimp cleans an address from an audience (it bounced).';
    }
}
