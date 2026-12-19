<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;

/**
 * Shared request handling for the Google Tasks node family.
 */
abstract class AbstractGoogleTasksNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://tasks.googleapis.com/tasks/v1';
    }

    protected function appName(): string
    {
        return 'Google Tasks';
    }

    /**
     * `/lists/{id}/tasks` (and `/{taskId}` when given). A list defaults to
     * the account's main one, which Tasks calls `@default`.
     *
     * @param  array<string, mixed>  $config
     */
    protected function tasksPath(array $config, ?string $taskId = null): string
    {
        $path = '/lists/'.rawurlencode(Cast::string(($config['task_list_id'] ?? '') ?: '@default')).'/tasks';

        return $taskId === null ? $path : $path.'/'.rawurlencode($taskId);
    }

    /**
     * A due date as Tasks wants it: midnight UTC of the day given (Tasks
     * keeps only the date). Empty when none was given.
     */
    protected function dueDate(mixed $value): ?string
    {
        $value = trim(Cast::string($value));

        return $value === '' ? null : substr($value, 0, 10).'T00:00:00.000Z';
    }
}
