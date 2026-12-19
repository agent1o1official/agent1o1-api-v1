<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Support\Facades\Date;

/**
 * Task lists, and the open tasks in one of them.
 */
class GoogleTasksOptions extends HttpOptionsSource
{
    private const string BASE_URL = 'https://tasks.googleapis.com/tasks/v1';

    private const int PAGE_SIZE = 100;

    public function sources(): array
    {
        return ['google_tasks.lists', 'google_tasks.tasks'];
    }

    protected function appName(): string
    {
        return 'Google Tasks';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $source === 'google_tasks.tasks' ? $this->tasks($query) : $this->lists($query);
    }

    /**
     * The main list first, as the value `@default`: what the nodes use anyway.
     */
    private function lists(NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->getJson($query, self::BASE_URL.'/users/@me/lists', [
            'maxResults' => self::PAGE_SIZE,
            'pageToken' => $query->cursor,
        ]);

        $options = collect(Cast::rows($body['items'] ?? []))
            ->filter(fn (array $list): bool => isset($list['id']) && $query->matches(Cast::string($list['title'] ?? '')))
            ->map(fn (array $list): NodeOption => new NodeOption(Cast::string($list['id']), $list['title'] ?? null));

        return new NodeOptionsPage($options, $body['nextPageToken'] ?? null);
    }

    /**
     * Tasks that aren't done yet, in the node's list (the main one by
     * default). Tasks has no search, so the filter runs on the page loaded.
     */
    private function tasks(NodeOptionsQuery $query): NodeOptionsPage
    {
        $listId = rawurlencode(Cast::string($query->configString('task_list_id', '@default')));

        $body = $this->getJson($query, self::BASE_URL."/lists/{$listId}/tasks", [
            'maxResults' => self::PAGE_SIZE,
            'showCompleted' => 'false',
            'pageToken' => $query->cursor,
        ]);

        $options = collect(Cast::rows($body['items'] ?? []))
            ->filter(fn (array $task): bool => isset($task['id']) && $query->matches(Cast::string($task['title'] ?? '')))
            ->map(fn (array $task): NodeOption => new NodeOption(
                Cast::string($task['id']),
                ($task['title'] ?? '') ?: '(no title)',
                isset($task['due']) ? 'Due '.Date::parse(Cast::string($task['due']))->toFormattedDateString() : null,
            ));

        return new NodeOptionsPage($options, $body['nextPageToken'] ?? null);
    }
}
