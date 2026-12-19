<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_completed_tasks', category: 'asana')]
class AsanaListCompletedTasksNode extends AbstractAsanaTaskTriggerNode
{
    public function name(): string
    {
        return 'Asana: List Completed Tasks';
    }

    public function description(): string
    {
        return 'Lists the tasks completed lately in a project, most recent first. As a trigger it starts the flow for each one. Instant, with a check every few minutes.';
    }

    protected function kind(): string
    {
        return 'completed';
    }

    public function triggerName(): string
    {
        return 'Asana: Task completed';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a task in a project is completed. Instant, with a check every few minutes.';
    }
}
