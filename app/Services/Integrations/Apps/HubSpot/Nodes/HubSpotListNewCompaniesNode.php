<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_list_new_companies', category: 'hubspot')]
class HubSpotListNewCompaniesNode extends AbstractHubSpotRecordTriggerNode
{
    public function name(): string
    {
        return 'HubSpot: List New Companies';
    }

    public function description(): string
    {
        return 'Lists the companies created lately, newest first. As a trigger it starts the flow for each one. Checks every few minutes.';
    }

    protected function object(): string
    {
        return 'companies';
    }

    protected function createdOnly(): bool
    {
        return true;
    }

    public function triggerName(): string
    {
        return 'HubSpot: New company';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a company is created in HubSpot. Checks every few minutes.';
    }
}
