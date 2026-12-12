<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_list_changed_tasks', category: 'zoho_projects')]
class ZohoProjectsListChangedTasksNode extends AbstractZohoProjectsRecordTriggerNode
{
    public function name(): string
    {
        return 'Zoho Projects: List Changed Tasks';
    }

    public function description(): string
    {
        return 'Lists the tasks changed lately, newest first. As a trigger it starts the flow each time one changes. Checked every few minutes.';
    }

    protected function path(): string
    {
        return '/tasks';
    }

    protected function collection(): string
    {
        return 'tasks';
    }

    protected function createdOnly(): bool
    {
        return false;
    }

    protected function shape(array $record): array
    {
        return $this->shapeTask($record);
    }

    public function triggerName(): string
    {
        return 'Zoho Projects: Task updated';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a task is changed in Zoho Projects. Checked every few minutes.';
    }
}
