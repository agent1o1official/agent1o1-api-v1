<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_new_persons', category: 'pipedrive')]
class PipedriveListNewPeopleNode extends AbstractPipedriveRecordTriggerNode
{
    public function name(): string
    {
        return 'Pipedrive: List New People';
    }

    public function description(): string
    {
        return 'Lists the persons added lately, newest first. As a trigger it starts the flow for each one. Instant, with a check every few minutes.';
    }

    protected function collection(): string
    {
        return 'persons';
    }

    protected function createdOnly(): bool
    {
        return true;
    }

    public function triggerName(): string
    {
        return 'Pipedrive: New person';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a person is added in Pipedrive. Instant, with a check every few minutes.';
    }
}
