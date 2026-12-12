<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_updated_tasks', category: 'asana')]
class AsanaListUpdatedTasksNode extends AbstractAsanaTaskTriggerNode
{
    public function name(): string
    {
        return 'Asana: List Changed Tasks';
    }

    public function description(): string
    {
        return 'Lists the tasks changed lately in a project, most recent first (a task changed twice appears as two events). As a trigger it starts the flow for each one. Instant, with a check every few minutes.';
    }

    protected function kind(): string
    {
        return 'modified';
    }

    public function triggerName(): string
    {
        return 'Asana: Task changed';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a task in a project is changed in any way, including being created or completed. Instant, with a check every few minutes.';
    }
}
