<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_tasks_list_completed_tasks', category: 'google_tasks')]
class GoogleTasksListCompletedTasksNode extends AbstractGoogleTasksNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    /**
     * How far back a poll looks for tasks finished since it last ran.
     */
    private const int TRIGGER_WINDOW_HOURS = 24;

    public function name(): string
    {
        return 'Google Tasks: List Completed Tasks';
    }

    public function description(): string
    {
        return 'Lists the tasks marked done lately.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'task_list_id' => Field::dynamic('Task list', 'google_tasks.lists', 'Defaults to your main list.', '@default'),
                'completed_within_hours' => Field::integer('Completed within (hours)', 'Only tasks finished this recently.', 24, 1, 720),
                'max_results' => Field::integer('Max results', null, 50, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, $this->tasksPath($config), $config, [
            'maxResults' => $config['max_results'] ?? 50,
            'showCompleted' => 'true',
            // Finished tasks are "hidden" once the list is cleared; they still count.
            'showHidden' => 'true',
            'completedMin' => now()->subHours(Cast::int($config['completed_within_hours'] ?? 24))->utc()->format('Y-m-d\TH:i:s.000\Z'),
        ]);
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'items';
    }

    /**
     * A task is completed once; reopening and finishing it again is a new
     * completion, told apart by the time it finished.
     */
    public function triggerItemId(array $item): string
    {
        return isset($item['id']) ? Cast::string($item['id']).':'.Cast::string($item['completed'] ?? '') : '';
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Google Tasks: Task completed';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when a task is marked done.';
    }

    /**
     * Look back as far as the poll window, with a wide page.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'completed_within_hours' => self::TRIGGER_WINDOW_HOURS, 'max_results' => 100];
    }

    /**
     * The default minutes between polls when used as a trigger.
     */
    public function triggerPollMinutes(): int
    {
        return 10;
    }
}
