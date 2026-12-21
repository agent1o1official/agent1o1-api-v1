<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleTasks\Nodes\GoogleTasksListCompletedTasksNode;
use App\Services\Integrations\Apps\GoogleTasks\Nodes\GoogleTasksListTasksNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_tasks')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Tasks node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleTasksNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

it('registers every google tasks node under the google_tasks category', function (): void {
    foreach (['list_task_lists', 'create_task_list', 'list_tasks', 'create_task', 'update_task', 'delete_task'] as $suffix) {
        expect(AsNode::of(resolve(NodeRegistry::class)->resolve("google_tasks_{$suffix}")::class)?->category)->toBe('google_tasks');
    }
});

it('lists task lists in a flat shape', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => [['id' => 'l1', 'title' => 'Work', 'updated' => '2026-01-01T00:00:00Z']]])]);

    $output = runGoogleTasksNode('google_tasks_list_task_lists');

    expect($output)->toBe(['task_lists' => [['id' => 'l1', 'title' => 'Work', 'updated' => '2026-01-01T00:00:00Z']]]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer ya29-test') && str_contains($request->url(), '/tasks/v1/users/@me/lists'));
});

it('creates a task list', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['id' => 'l2', 'title' => 'Groceries'])]);

    runGoogleTasksNode('google_tasks_create_task_list', ['title' => 'Groceries']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['title'] === 'Groceries');
});

it('lists open tasks of the default list and hides completed ones', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => [['id' => 't1', 'title' => 'Pay rent']]])]);

    runGoogleTasksNode('google_tasks_list_tasks', ['due_before' => '2026-02-01T10:00:00Z']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/lists/%40default/tasks')
        && str_contains($request->url(), 'showCompleted=false')
        && str_contains($request->url(), 'dueMax=2026-02-01T00%3A00%3A00.000Z')
        && ! str_contains($request->url(), 'showHidden'));
});

it('includes completed and hidden tasks when asked', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => []])]);

    runGoogleTasksNode('google_tasks_list_tasks', ['task_list_id' => 'l1', 'show_completed' => true]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/lists/l1/tasks') && str_contains($request->url(), 'showCompleted=true') && str_contains($request->url(), 'showHidden=true'));
});

it('works as a new task trigger keyed by task id', function (): void {
    $node = resolve(GoogleTasksListTasksNode::class);

    expect($node->triggerItems(['items' => [['id' => 't1'], ['id' => 't2'], 'junk']], []))->toHaveCount(2)
        ->and($node->triggerItemId(['id' => 't1']))->toBe('t1')
        ->and($node->triggerName())->toBe('Google Tasks: New task')
        ->and($node->triggerReadConfig([])['max_results'])->toBe(100);
});

it('creates a task with notes, a due date and a parent', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['id' => 't9'])]);

    runGoogleTasksNode('google_tasks_create_task', [
        'task_list_id' => 'l1', 'title' => 'Draft', 'notes' => 'ask Ada', 'due' => '2026-03-05T18:30:00+05:30', 'parent_id' => 'p1',
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/lists/l1/tasks?parent=p1')
        && $request->data() === ['title' => 'Draft', 'notes' => 'ask Ada', 'due' => '2026-03-05T00:00:00.000Z']);
});

it('creates a bare task without empty fields', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['id' => 't9'])]);

    runGoogleTasksNode('google_tasks_create_task', ['title' => 'Call', 'notes' => '', 'due' => '']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/lists/%40default/tasks') && $request->data() === ['title' => 'Call']);
});

it('marks a task done', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['id' => 't1', 'status' => 'completed'])]);

    runGoogleTasksNode('google_tasks_update_task', ['task_id' => 't1', 'status' => 'completed']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && $request->data() === ['status' => 'completed']);
});

it('reopens a task and clears its completion time', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['id' => 't1'])]);

    runGoogleTasksNode('google_tasks_update_task', ['task_id' => 't1', 'status' => 'needsAction']);

    Http::assertSent(fn (Request $request): bool => $request->body() === '{"status":"needsAction","completed":null}');
});

it('refuses a task update that changes nothing', function (): void {
    Http::fake();

    runGoogleTasksNode('google_tasks_update_task', ['task_id' => 't1']);
})->throws(InvalidArgumentException::class, 'at least one field');

it('deletes a task', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response('', 204)]);

    $output = runGoogleTasksNode('google_tasks_delete_task', ['task_list_id' => 'l1', 'task_id' => 't/1']);

    expect($output)->toBe(['deleted' => true, 'task_id' => 't/1']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/lists/l1/tasks/t%2F1'));
});

it('surfaces a tasks api error', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['error' => ['message' => 'Invalid task list ID']], 400)]);

    runGoogleTasksNode('google_tasks_list_tasks', ['task_list_id' => 'bad']);
})->throws(RuntimeException::class, 'Google Tasks API error');

it('needs a connected account', function (): void {
    ConnectorCredential::query()->delete();

    runGoogleTasksNode('google_tasks_list_tasks');
})->throws(ConnectorFailed::class, 'Connect a Google Tasks account');

it('reads only the tasks changed in the last day for the new task trigger', function (): void {
    Date::setTestNow('2026-03-01 10:00:00');
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => []])]);

    runGoogleTasksNode('google_tasks_list_tasks', resolve(GoogleTasksListTasksNode::class)->triggerReadConfig([]));

    Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'updatedMin=2026-02-28T10:00:00.000Z') && str_contains($request->url(), 'maxResults=100'));
    Date::setTestNow();
});

it('lists every task as an action when no changed-since time is set', function (): void {
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => []])]);

    runGoogleTasksNode('google_tasks_list_tasks');

    Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'updatedMin'));
});

it('lists tasks marked done lately, hidden ones included', function (): void {
    Date::setTestNow('2026-03-01 10:00:00');
    Http::fake(['tasks.googleapis.com/*' => Http::response(['items' => [['id' => 't1', 'status' => 'completed', 'completed' => '2026-03-01T09:00:00.000Z']]])]);
    $node = resolve(GoogleTasksListCompletedTasksNode::class);

    $output = runGoogleTasksNode('google_tasks_list_completed_tasks', ['completed_within_hours' => 2]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'showCompleted=true')
        && str_contains($request->url(), 'showHidden=true')
        && str_contains(urldecode($request->url()), 'completedMin=2026-03-01T08:00:00.000Z'));
    expect($node->triggerItems($output, []))->toHaveCount(1)
        ->and($node->triggerItemId($output['items'][0]))->toBe('t1:2026-03-01T09:00:00.000Z')
        ->and($node->triggerName())->toBe('Google Tasks: Task completed')
        ->and($node->triggerReadConfig([])['completed_within_hours'])->toBe(24);
    Date::setTestNow();
});

it('counts finishing a reopened task again as a new completion', function (): void {
    $node = resolve(GoogleTasksListCompletedTasksNode::class);

    expect($node->triggerItemId(['id' => 't1', 'completed' => '2026-03-01T09:00:00.000Z']))
        ->not->toBe($node->triggerItemId(['id' => 't1', 'completed' => '2026-03-02T09:00:00.000Z']));
});
