<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'clickup_create_time_entry', category: 'clickup')]
class ClickUpCreateTimeEntryNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Log Time';
    }

    public function description(): string
    {
        return 'Records time spent on a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['workspace_id', 'task_id', 'minutes'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
                'minutes' => Field::integer('Minutes', null, 30, 1, 1440),
                'started_at' => Field::advanced(Field::datetime('Started', 'Empty is now.')),
                'description' => Field::advanced(Field::text('Note')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $workspace = $this->numericId($config, 'workspace_id', 'The workspace');
        $minutes = Cast::int($config['minutes'] ?? 0);

        if ($minutes < 1 || $minutes > 1440) {
            throw new InvalidArgumentException('Minutes must be between 1 and 1440.');
        }

        $entry = (array) ($this->clickup($context, $config, 'POST', "/team/{$workspace}/time_entries", [], [
            'tid' => $this->taskId($config),
            'start' => $this->millis($config, 'started_at') ?? now()->getTimestampMs(),
            'duration' => $minutes * 60000,
            'description' => filled($config['description'] ?? null) ? trim(Cast::string($config['description'])) : null,
        ])['data'] ?? []);

        return ['id' => $entry['id'] ?? null, 'task_id' => trim(Cast::string($config['task_id'])), 'minutes' => $minutes];
    }
}
