<?php

declare(strict_types=1);

use App\Enums\Triggers\SubscriptionStatus;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Auth\User;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Asana\AsanaOptions;
use App\Services\Integrations\Apps\Asana\Nodes\AbstractAsanaNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaAddCommentNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaCompleteTaskNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaCreateTaskNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListCommentsNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListCompletedTasksNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListNewTasksNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListProjectsNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListTasksNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaListUpdatedTasksNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaMoveTaskToSectionNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaSearchTasksNode;
use App\Services\Integrations\Apps\Asana\Nodes\AsanaUpdateTaskNode;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\AsanaSource;
use App\Services\Triggers\Push\WatchManager;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function asanaConfig(array $config = []): array
{
    return $config;
}

/**
 * Answer Asana. A key is "METHOD /path" under /api/1.0 (a trailing * takes any
 * id); the value is the JSON body, or a closure returning a response. A route
 * nobody answers is a 404, so a node that calls something unexpected fails the
 * test.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeAsana(array $routes): void
{
    Http::swap(new Factory);
    Http::fake(['app.asana.com/*' => function (Request $request) use ($routes) {
        $key = $request->method().' '.preg_replace('~^/api/1\.0~', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response(['errors' => [['message' => "Nothing fakes {$key}"]]], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer ?? ['data' => []]);
    }]);
}

/**
 * The request made to a route.
 */
function asanaRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/api/1\.0~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH)) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * The `data` of the body sent to a route.
 *
 * @return array<string, mixed>
 */
function asanaData(string $route): array
{
    return (array) (json_decode(asanaRequest($route)->body(), true)['data'] ?? []);
}

/**
 * @return array<string, string>
 */
function asanaQuery(string $route): array
{
    parse_str((string) parse_url(asanaRequest($route)->url(), PHP_URL_QUERY), $query);

    return $query;
}

/**
 * @param  array<string, mixed>  $extra
 *
 * @return array<string, mixed>
 */
function asanaTask(string $gid = '1001', array $extra = []): array
{
    return ['gid' => $gid, 'name' => 'Write the email', 'notes' => 'Draft it', 'completed' => false, 'completed_at' => null, 'created_at' => now()->subMinutes(10)->toIso8601String(), 'modified_at' => now()->subMinutes(5)->toIso8601String(), 'due_on' => '2026-03-31', 'permalink_url' => 'https://app.asana.com/0/1/'.$gid, 'assignee' => ['gid' => '7', 'name' => 'Ada', 'email' => 'ada@example.com'], 'projects' => [['gid' => '55', 'name' => 'Launch']], 'memberships' => [['section' => ['name' => 'To do']]], 'tags' => [['name' => 'Urgent']], 'num_subtasks' => 2, ...$extra];
}

describe('asana nodes', function (): void {
    it('registers the nodes under the asana connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'asana_'));

        expect(count($types))->toBeGreaterThanOrEqual(30);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractAsanaNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('asana');
        }
    });

    it('creates a task in a project and section, wrapped in data, with a bearer token', function (): void {
        fakeAsana(['POST /tasks' => ['data' => asanaTask()]]);

        $output = (new AsanaCreateTaskNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig(['name' => ' Write the email ', 'notes' => 'Draft it', 'project_id' => '55', 'section_id' => '66', 'assignee' => 'me', 'due_on' => '2026-03-31T09:00:00Z', 'tag_ids' => ['9']]));

        expect($output)->toMatchArray(['id' => '1001', 'name' => 'Write the email', 'assignee' => 'Ada', 'assignee_email' => 'ada@example.com', 'projects' => ['Launch'], 'sections' => ['To do'], 'tags' => ['Urgent'], 'url' => 'https://app.asana.com/0/1/1001'])
            ->and(asanaData('POST /tasks'))->toBe(['name' => 'Write the email', 'notes' => 'Draft it', 'projects' => ['55'], 'memberships' => [['project' => '55', 'section' => '66']], 'assignee' => 'me', 'due_on' => '2026-03-31', 'tags' => ['9']]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer asana_pat'));
    });

    it('uses the account\'s first workspace for a task outside a project', function (): void {
        fakeAsana(['GET /users/me' => ['data' => ['workspaces' => [['gid' => '12']]]], 'POST /tasks' => ['data' => asanaTask()]]);

        (new AsanaCreateTaskNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig(['name' => 'Loose task']));

        expect(asanaData('POST /tasks'))->toBe(['name' => 'Loose task', 'workspace' => '12']);
    });

    it('checks ids, assignees and changes before calling Asana', function (): void {
        $node = new AsanaCreateTaskNode;
        $run = appContext('asana', ['api_key' => 'asana_pat']);
        fakeAsana([]);

        expect(fn (): array => $node->execute($run, asanaConfig(['name' => 'x', 'project_id' => '../projects'])))->toThrow(InvalidArgumentException::class, 'must be an Asana id')
            ->and(fn (): array => $node->execute($run, asanaConfig(['name' => 'x', 'project_id' => '55', 'assignee' => 'someone else'])))->toThrow(InvalidArgumentException::class, 'Assign to "me"')
            ->and(fn (): array => $node->execute($run, asanaConfig(['project_id' => '55'])))->toThrow(InvalidArgumentException::class, 'The name is required')
            ->and(fn (): array => (new AsanaUpdateTaskNode)->execute($run, asanaConfig(['task_id' => '1001'])))->toThrow(InvalidArgumentException::class, 'Change at least one thing');
        Http::assertNothingSent();
    });

    it('updates only what is filled in, and completes or reopens', function (): void {
        fakeAsana(['PUT /tasks/1001' => ['data' => asanaTask('1001', ['completed' => true, 'completed_at' => '2026-03-01T10:00:00.000Z'])]]);
        $run = appContext('asana', ['api_key' => 'asana_pat']);

        $updated = (new AsanaUpdateTaskNode)->execute($run, asanaConfig(['task_id' => '1001', 'assignee' => 'ada@example.com', 'completed' => 'done']));
        expect($updated['completed'])->toBeTrue()->and(asanaData('PUT /tasks/1001'))->toBe(['assignee' => 'ada@example.com', 'completed' => true]);

        fakeAsana(['PUT /tasks/1001' => ['data' => ['gid' => '1001', 'name' => 'x', 'completed' => false]]]);
        $reopened = (new AsanaCompleteTaskNode)->execute($run, asanaConfig(['task_id' => '1001', 'state' => 'open']));

        expect($reopened)->toBe(['id' => '1001', 'name' => 'x', 'completed' => false, 'completed_at' => null])
            ->and(asanaData('PUT /tasks/1001'))->toBe(['completed' => false]);
    });

    it('pages through a project\'s tasks by offset, and keeps the completed ones when asked', function (): void {
        fakeAsana(['GET /projects/55/tasks' => fn (Request $request): array => str_contains($request->url(), 'offset=off1')
            ? ['data' => [asanaTask('1003', ['completed' => true])], 'next_page' => null]
            : ['data' => [asanaTask('1001'), asanaTask('1002', ['completed' => true])], 'next_page' => ['offset' => 'off1']]]);

        $output = (new AsanaListTasksNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig(['project_id' => '55', 'status' => 'done', 'limit' => 150, 'modified_after' => '2026-03-01T00:00:00Z']));

        expect(array_column($output['tasks'], 'id'))->toBe(['1002', '1003']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'modified_since=2026-03-01T00:00:00+00:00') || str_contains($request->url(), 'modified_since='));
        expect(fn (): array => (new AsanaListTasksNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig()))->toThrow(InvalidArgumentException::class, 'Pick a project, a section or an assignee');
    });

    it('lists comments only, not the activity around them', function (): void {
        fakeAsana(['GET /tasks/1001/stories' => ['data' => [
            ['gid' => 's1', 'type' => 'system', 'resource_subtype' => 'assigned', 'text' => 'assigned to Ada'],
            ['gid' => 's2', 'type' => 'comment', 'resource_subtype' => 'comment_added', 'text' => 'Looks good', 'created_at' => '2026-03-01T10:00:00.000Z', 'created_by' => ['name' => 'Ada']],
        ]]]);

        $output = (new AsanaListCommentsNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig(['task_id' => '1001']));

        expect($output['comments'])->toBe([['id' => 's2', 'text' => 'Looks good', 'created_at' => '2026-03-01T10:00:00.000Z', 'author' => 'Ada']]);
    });

    it('comments, moves a task to a section, and lists projects of the first workspace', function (): void {
        fakeAsana([
            'POST /tasks/1001/stories' => ['data' => ['gid' => 's3', 'text' => 'Thanks', 'created_at' => '2026-03-01T10:00:00.000Z', 'created_by' => ['name' => 'Ada']]],
            'POST /sections/66/addTask' => ['data' => []],
            'GET /users/me' => ['data' => ['workspaces' => [['gid' => '12']]]],
            'GET /projects' => ['data' => [['gid' => '55', 'name' => 'Launch', 'archived' => false]]],
        ]);
        $run = appContext('asana', ['api_key' => 'asana_pat']);

        $comment = (new AsanaAddCommentNode)->execute($run, asanaConfig(['task_id' => '1001', 'text' => 'Thanks']));
        $moved = (new AsanaMoveTaskToSectionNode)->execute($run, asanaConfig(['task_id' => '1001', 'section_id' => '66']));
        $projects = (new AsanaListProjectsNode)->execute($run, asanaConfig());

        expect($comment)->toMatchArray(['id' => 's3', 'text' => 'Thanks', 'author' => 'Ada'])
            ->and($moved)->toBe(['moved' => true, 'task_id' => '1001', 'section_id' => '66'])
            ->and(asanaData('POST /sections/66/addTask'))->toBe(['task' => '1001'])
            ->and($projects['projects'][0])->toMatchArray(['id' => '55', 'name' => 'Launch'])
            ->and(asanaQuery('GET /projects'))->toMatchArray(['workspace' => '12', 'archived' => 'false']);
    });

    it('says a search needs a paid plan, using what Asana said', function (): void {
        fakeAsana(['GET /workspaces/12/tasks/search' => fn () => Http::response(['errors' => [['message' => 'Search is available to premium users only']]], 402)]);

        expect(fn (): array => (new AsanaSearchTasksNode)->execute(appContext('asana', ['api_key' => 'asana_pat']), asanaConfig(['workspace_id' => '12', 'text' => 'launch'])))
            ->toThrow(RuntimeException::class, 'Asana error: Search is available to premium users only. This needs a paid Asana plan.');
    });
});

describe('asana dropdowns', function (): void {
    it('lists projects of the chosen workspace with the next page, and sections of a project', function (): void {
        fakeAsana([
            'GET /projects' => ['data' => [['gid' => '55', 'name' => 'Launch'], ['gid' => '56', 'name' => 'Hiring']], 'next_page' => ['offset' => 'nx']],
            'GET /projects/55/sections' => ['data' => [['gid' => '66', 'name' => 'To do']]],
        ]);
        $workspace = Workspace::factory()->create();
        $query = fn (array $config, ?string $search = null): NodeOptionsQuery => new NodeOptionsQuery($workspace, User::factory()->create(), $config, 'asana_pat', $search);
        $source = resolve(AsanaOptions::class);

        expect($source->load('asana.projects', $query(['workspace_id' => '12']))->toArray())->toBe(['options' => [['value' => '55', 'label' => 'Launch'], ['value' => '56', 'label' => 'Hiring']], 'next_cursor' => 'nx'])
            ->and(array_column($source->load('asana.projects', $query(['workspace_id' => '12'], 'hir'))->toArray()['options'], 'label'))->toBe(['Hiring'])
            ->and($source->load('asana.sections', $query(['project_id' => '55']))->toArray()['options'])->toBe([['value' => '66', 'label' => 'To do']])
            ->and($source->load('asana.sections', $query([]))->toArray()['options'])->toBe([]);
    });
});

/**
 * A published workflow whose first step is an Asana task reader switched on as a
 * trigger, with its subscription synced against a faked Asana.
 *
 * @param  array<string, mixed>  $nodeConfig
 * @param  array<string, mixed>  $routes
 */
function asanaTrigger(string $nodeType = 'asana_list_new_tasks', array $nodeConfig = [], array $routes = [], bool $sync = true): Trigger
{
    Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);
    fakeAsana($routes);

    $workspace = Workspace::factory()->create();
    $workflow = appWorkflow($workspace);
    $credential = connectAccount('asana', ['api_key' => 'asana_pat'], $workspace);

    publishAppGraph($workflow, [
        'nodes' => [
            ['key' => 'start', 'type' => $nodeType, 'config' => ['credential_id' => $credential->id, 'activate' => true, 'project_id' => '55', ...$nodeConfig]],
            ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
        ],
        'edges' => [['from' => 'start', 'to' => 'next']],
    ]);

    $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();

    if ($sync) {
        dispatch_sync(new SyncTriggerSubscriptionJob($trigger->id));
    }

    return $trigger->fresh();
}

describe('asana triggers', function (): void {
    it('polls new tasks: a baseline first, then one run for each', function (): void {
        $trigger = asanaTrigger(sync: false);
        $poll = fn (array $ids) => fakeAsana(['GET /projects/55/tasks' => ['data' => array_map(fn (string $id): array => asanaTask($id), $ids)]]);

        $poll(['1001']);
        pollNow(new PollTriggerJob($trigger));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll(['1003', '1002', '1001']);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['1002', '1003']);
    });

    it('tells created, completed and changed tasks apart', function (): void {
        fakeAsana(['GET /projects/55/tasks' => ['data' => [
            asanaTask('1', ['created_at' => now()->subMinutes(10)->toIso8601String(), 'modified_at' => now()->subMinutes(1)->toIso8601String()]),
            asanaTask('2', ['created_at' => now()->subDays(3)->toIso8601String(), 'completed' => true, 'completed_at' => now()->subMinutes(2)->toIso8601String(), 'modified_at' => now()->subMinutes(2)->toIso8601String()]),
            asanaTask('3', ['created_at' => now()->subDays(3)->toIso8601String(), 'completed' => true, 'completed_at' => now()->subDays(2)->toIso8601String(), 'modified_at' => now()->subMinutes(3)->toIso8601String()]),
        ]]]);
        $run = appContext('asana', ['api_key' => 'asana_pat']);
        $config = asanaConfig(['project_id' => '55', 'changed_within_minutes' => 60]);

        $created = (new AsanaListNewTasksNode)->execute($run, $config);
        $completed = (new AsanaListCompletedTasksNode)->execute($run, $config);
        $changed = (new AsanaListUpdatedTasksNode)->execute($run, $config);

        expect(array_column($created['tasks'], 'id'))->toBe(['1'])
            ->and(array_column($completed['tasks'], 'id'))->toBe(['2'])
            ->and(array_column($changed['tasks'], 'id'))->toBe(['1', '2', '3']);

        $node = new AsanaListUpdatedTasksNode;
        expect($node->triggerItemId(['id' => '1', 'modified_at' => 'a']))->not->toBe($node->triggerItemId(['id' => '1', 'modified_at' => 'b']))
            ->and((new AsanaListNewTasksNode)->triggerItemId(['id' => '1', 'modified_at' => 'a']))->toBe('1');
    });
});

describe('asana instant delivery', function (): void {
    it('creates a webhook on the project, answers Asana\'s handshake, and starts a poll when a change arrives', function (): void {
        $trigger = asanaTrigger(routes: ['POST /webhooks' => ['data' => ['gid' => 'wh1', 'active' => true]]]);
        $watch = ProviderWatch::query()->sole();

        expect($watch->resource_key)->toBe('55')
            ->and($watch->external_id)->toBe('wh1')
            ->and($trigger->subscription->status)->toBe(SubscriptionStatus::Active)
            ->and(asanaData('POST /webhooks'))->toBe(['resource' => '55', 'target' => url('/api/hooks/apps/asana').'?token='.$watch->secret]);

        test()->postJson('/api/hooks/apps/asana?token='.$watch->secret, [], ['X-Hook-Secret' => 'handshake-secret'])->assertOk()->assertHeader('X-Hook-Secret', 'handshake-secret');
        Queue::assertNotPushed(PollTriggerJob::class);

        test()->postJson('/api/hooks/apps/asana?token='.$watch->secret, ['events' => []])->assertOk();
        Queue::assertNotPushed(PollTriggerJob::class);

        $body = ['events' => [['action' => 'added', 'resource' => ['gid' => '1001', 'resource_type' => 'task']]]];
        test()->postJson('/api/hooks/apps/asana?token='.$watch->secret, $body)->assertOk();
        test()->postJson('/api/hooks/apps/asana?token='.$watch->secret, $body)->assertOk();

        Queue::assertPushed(PollTriggerJob::class, 1);
    });

    it('does not register without a numeric project', function (): void {
        $trigger = asanaTrigger(nodeConfig: ['project_id' => '{{ trigger.project }}'], routes: ['POST /webhooks' => ['data' => ['gid' => 'wh1']]]);

        expect($trigger->subscription)->toBeNull()->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('refuses a wrong or missing token, even with a handshake header, and is closed while the switch is off', function (): void {
        asanaTrigger(routes: ['POST /webhooks' => ['data' => ['gid' => 'wh1']]]);
        $watch = ProviderWatch::query()->sole();

        test()->postJson('/api/hooks/apps/asana?token=nope', [], ['X-Hook-Secret' => 'x'])->assertUnauthorized();
        test()->postJson('/api/hooks/apps/asana', ['events' => [['action' => 'added']]])->assertUnauthorized();
        config(['triggers.push.asana.enabled' => false]);
        test()->postJson('/api/hooks/apps/asana?token='.$watch->secret, ['events' => [['action' => 'added']]])->assertNotFound();

        Queue::assertNotPushed(PollTriggerJob::class);
    });

    it('says so when Asana refuses the webhook, and drops the watch', function (): void {
        $trigger = asanaTrigger(routes: ['POST /webhooks' => fn () => Http::response(['errors' => [['message' => 'Could not complete activation handshake']]], 400)]);

        expect($trigger->subscription->status)->toBe(SubscriptionStatus::Failed)->and($trigger->subscription->last_error)->toContain('400')->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('makes the webhook again when Asana turned it off or lost it, and removes it with the watch', function (): void {
        asanaTrigger(routes: ['POST /webhooks' => ['data' => ['gid' => 'wh1']]]);
        $watch = ProviderWatch::query()->sole();
        $source = resolve(AsanaSource::class);

        fakeAsana(['GET /webhooks/wh1' => ['data' => ['gid' => 'wh1', 'active' => false]], 'POST /webhooks' => ['data' => ['gid' => 'wh2']], 'DELETE /webhooks/wh1' => ['data' => []]]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        expect($watch->fresh()->external_id)->toBe('wh2');
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && parse_url($request->url(), PHP_URL_PATH) === '/api/1.0/webhooks/wh1');

        fakeAsana(['GET /webhooks/wh2' => ['data' => ['gid' => 'wh2', 'active' => true]]]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');

        fakeAsana(['DELETE /webhooks/wh2' => ['data' => []]]);
        resolve(WatchManager::class)->remove($source, $watch->fresh());
        expect(ProviderWatch::query()->count())->toBe(0);
    });
});
