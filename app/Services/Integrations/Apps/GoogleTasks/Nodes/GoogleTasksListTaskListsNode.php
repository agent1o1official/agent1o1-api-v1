<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_tasks_list_task_lists', category: 'google_tasks')]
class GoogleTasksListTaskListsNode extends AbstractGoogleTasksNode
{
    public function name(): string
    {
        return 'Google Tasks: List Task Lists';
    }

    public function description(): string
    {
        return 'Lists the account\'s task lists.';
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
                'max_results' => Field::integer('Max results', null, 100, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/users/@me/lists', $config, ['maxResults' => $config['max_results'] ?? 100]);

        return ['task_lists' => array_map(fn (array $list): array => [
            'id' => $list['id'] ?? null,
            'title' => $list['title'] ?? null,
            'updated' => $list['updated'] ?? null,
        ], Cast::rows($response['items'] ?? []))];
    }
}
