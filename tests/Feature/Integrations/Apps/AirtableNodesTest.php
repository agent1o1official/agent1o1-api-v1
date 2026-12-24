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
use App\Services\Integrations\Apps\Airtable\AirtableOptions;
use App\Services\Integrations\Apps\Airtable\Nodes\AbstractAirtableNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableAddCommentNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableCreateRecordNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableCreateRecordsNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableDeleteRecordNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableFindRecordNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableListRecordsNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableListUpdatedRecordsNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableUpdateRecordNode;
use App\Services\Integrations\Apps\Airtable\Nodes\AirtableUpsertRecordNode;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\AirtableSource;
use App\Services\Triggers\Push\WatchManager;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const AIRTABLE_BASE = 'appAbc123def456';
const AIRTABLE_REC = 'recAbc123def456';

/**
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function airtableConfig(array $config = []): array
{
    return ['access_token' => 'pat_test', 'base_id' => AIRTABLE_BASE, 'table' => 'Campaigns', ...$config];
}

/**
 * Answer Airtable. A key is "METHOD /path" under /v0, decoded (a trailing * takes
 * any id); the value is the JSON body, or a closure returning a response. A route
 * nobody answers is a 404, so a node that calls something unexpected fails the
 * test.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeAirtable(array $routes): void
{
    Http::swap(new Factory);
    Http::fake(['api.airtable.com/*' => function (Request $request) use ($routes) {
        $key = $request->method().' '.urldecode(preg_replace('~^/v0~', '', (string) parse_url($request->url(), PHP_URL_PATH)));
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response(['error' => ['type' => 'NOT_FOUND', 'message' => "Nothing fakes {$key}"]], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : Http::response($answer ?? []);
    }]);
}

/**
 * The request made to a route.
 */
function airtableRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.urldecode(preg_replace('~^/v0~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH))) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * @return array<string, mixed>
 */
function airtableBody(string $route): array
{
    return (array) json_decode(airtableRequest($route)->body(), true);
}

/**
 * The query string of a route's request, decoded, as a list of name=value parts.
 *
 * @return list<string>
 */
function airtableQuery(string $route): array
{
    return array_map(urldecode(...), array_values(array_filter(explode('&', (string) parse_url(airtableRequest($route)->url(), PHP_URL_QUERY)))));
}

/**
 * @param  array<string, mixed>  $fields
 *
 * @return array<string, mixed>
 */
function airtableRecord(string $id = AIRTABLE_REC, array $fields = ['Name' => 'Spring launch'], ?string $created = null): array
{
    return ['id' => $id, 'createdTime' => $created ?? now()->subMinutes(10)->toIso8601String(), 'fields' => $fields];
}

describe('airtable nodes', function (): void {
    it('registers the nodes under the airtable connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'airtable_'));

        expect(count($types))->toBeGreaterThanOrEqual(15);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractAirtableNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('airtable');
        }
    });

    it('creates a record with a bearer token, a typecast and the table name encoded', function (): void {
        fakeAirtable(['POST /'.AIRTABLE_BASE.'/Campaigns Q1' => airtableRecord()]);

        $output = (new AirtableCreateRecordNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['table' => 'Campaigns Q1', 'fields' => '{"Name": "Spring launch", "Budget": "1200"}']));

        expect($output['id'])->toBe(AIRTABLE_REC)->and((array) $output['fields'])->toBe(['Name' => 'Spring launch'])
            ->and(airtableBody('POST /'.AIRTABLE_BASE.'/Campaigns Q1'))->toBe(['fields' => ['Name' => 'Spring launch', 'Budget' => '1200'], 'typecast' => true]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer pat_test'));
    });

    it('checks ids and fields before calling Airtable', function (): void {
        fakeAirtable([]);
        $run = appContext('airtable', ['api_key' => 'pat_test']);
        $node = new AirtableCreateRecordNode;

        expect(fn (): array => $node->execute($run, airtableConfig(['base_id' => '../meta', 'fields' => '{"a": 1}'])))->toThrow(InvalidArgumentException::class, 'not an Airtable base id')
            ->and(fn (): array => $node->execute($run, airtableConfig(['table' => '', 'fields' => '{"a": 1}'])))->toThrow(InvalidArgumentException::class, 'The table is required')
            ->and(fn (): array => $node->execute($run, airtableConfig(['fields' => '["a"]'])))->toThrow(InvalidArgumentException::class, 'JSON object')
            ->and(fn (): array => $node->execute($run, airtableConfig(['fields' => '{}'])))->toThrow(InvalidArgumentException::class, 'JSON object')
            ->and(fn (): array => (new AirtableUpdateRecordNode)->execute($run, airtableConfig(['record_id' => 'abc', 'fields' => '{"a": 1}'])))->toThrow(InvalidArgumentException::class, 'not an Airtable record id');
        Http::assertNothingSent();
    });

    it('creates many records ten at a time', function (): void {
        fakeAirtable(['POST /'.AIRTABLE_BASE.'/Campaigns' => fn (Request $request): array => ['records' => array_map(fn (array $row): array => airtableRecord('rec'.Str::random(8), $row['fields']), json_decode($request->body(), true)['records'])]]);
        $rows = array_map(fn (int $i): array => ['Name' => "Row {$i}"], range(1, 23));

        $output = (new AirtableCreateRecordsNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['records' => json_encode($rows)]));

        expect($output['count'])->toBe(23);
        Http::assertSentCount(3);
        expect(fn (): array => (new AirtableCreateRecordsNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['records' => '[]'])))->toThrow(InvalidArgumentException::class, 'between 1 and 500');
    });

    it('updates only the fields given', function (): void {
        fakeAirtable(['PATCH /'.AIRTABLE_BASE.'/Campaigns/'.AIRTABLE_REC => airtableRecord(fields: ['Status' => 'Done'])]);

        $output = (new AirtableUpdateRecordNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['record_id' => AIRTABLE_REC, 'fields' => ['Status' => 'Done'], 'typecast' => false]));

        expect((array) $output['fields'])->toBe(['Status' => 'Done'])->and(airtableBody('PATCH /'.AIRTABLE_BASE.'/Campaigns/'.AIRTABLE_REC))->toBe(['fields' => ['Status' => 'Done'], 'typecast' => false]);
    });

    it('creates or updates by the fields it matches on, and says which it did', function (): void {
        fakeAirtable(['PATCH /'.AIRTABLE_BASE.'/Campaigns' => ['records' => [airtableRecord()], 'createdRecords' => [AIRTABLE_REC], 'updatedRecords' => []]]);
        $node = new AirtableUpsertRecordNode;
        $run = appContext('airtable', ['api_key' => 'pat_test']);

        $output = $node->execute($run, airtableConfig(['fields' => '{"Email": "ada@example.com", "Name": "Ada"}', 'match_fields' => ['Email']]));

        expect($output['created'])->toBeTrue()
            ->and(airtableBody('PATCH /'.AIRTABLE_BASE.'/Campaigns')['performUpsert'])->toBe(['fieldsToMergeOn' => ['Email']])
            ->and(fn (): array => $node->execute($run, airtableConfig(['fields' => '{"Name": "Ada"}', 'match_fields' => ['Email']])))->toThrow(InvalidArgumentException::class, 'must also be in Fields')
            ->and(fn (): array => $node->execute($run, airtableConfig(['fields' => '{"Name": "Ada"}', 'match_fields' => []])))->toThrow(InvalidArgumentException::class, 'one to three fields');
    });

    it('reads records page by page with the view, formula, sort and fields as Airtable spells them', function (): void {
        fakeAirtable(['GET /'.AIRTABLE_BASE.'/Campaigns' => fn (Request $request): array => str_contains($request->url(), 'offset=itr2')
            ? ['records' => [airtableRecord('recC')]]
            : ['records' => [airtableRecord('recA'), airtableRecord('recB')], 'offset' => 'itr2']]);

        $output = (new AirtableListRecordsNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['view' => 'Grid view', 'formula' => "{Status} = 'Todo'", 'sort_field' => 'Name', 'sort_direction' => 'desc', 'only_fields' => ['Name', 'Status'], 'limit' => 150]));

        expect(array_column($output['records'], 'id'))->toBe(['recA', 'recB', 'recC']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => ! str_contains($request->url(), 'offset=') && in_array("filterByFormula={Status} = 'Todo'", array_map(urldecode(...), explode('&', (string) parse_url($request->url(), PHP_URL_QUERY))), true) && str_contains(urldecode($request->url()), 'sort[0][field]=Name') && str_contains(urldecode($request->url()), 'sort[0][direction]=desc') && str_contains(urldecode($request->url()), 'fields[]=Name') && str_contains(urldecode($request->url()), 'fields[]=Status'));
    });

    it('finds a record by a field\'s value, quoting the value so it can\'t change the formula', function (): void {
        fakeAirtable(['GET /'.AIRTABLE_BASE.'/Campaigns' => ['records' => [airtableRecord()]]]);
        $run = appContext('airtable', ['api_key' => 'pat_test']);

        $found = (new AirtableFindRecordNode)->execute($run, airtableConfig(['field' => 'Email', 'value' => "o'brien') OR (1=1"]));

        expect($found['found'])->toBeTrue()->and($found['id'])->toBe(AIRTABLE_REC)
            ->and(airtableQuery('GET /'.AIRTABLE_BASE.'/Campaigns'))->toContain("filterByFormula={Email} = 'o\\'brien\\') OR (1=1'", 'maxRecords=1')
            ->and(fn (): array => (new AirtableFindRecordNode)->execute($run, airtableConfig(['field' => 'Email} = 1 OR {x', 'value' => 'a'])))->toThrow(InvalidArgumentException::class, 'without braces');

        fakeAirtable(['GET /'.AIRTABLE_BASE.'/Campaigns' => ['records' => []]]);

        expect((new AirtableFindRecordNode)->execute($run, airtableConfig(['field' => 'Email', 'value' => 'none'])))->toBe(['found' => false]);
    });

    it('deletes and comments on a record', function (): void {
        fakeAirtable([
            'DELETE /'.AIRTABLE_BASE.'/Campaigns/'.AIRTABLE_REC => ['deleted' => true, 'id' => AIRTABLE_REC],
            'POST /'.AIRTABLE_BASE.'/Campaigns/'.AIRTABLE_REC.'/comments' => ['id' => 'com1', 'text' => 'Looks good', 'author' => ['email' => 'ada@example.com'], 'createdTime' => '2026-03-01T10:00:00.000Z'],
        ]);
        $run = appContext('airtable', ['api_key' => 'pat_test']);

        expect((new AirtableDeleteRecordNode)->execute($run, airtableConfig(['record_id' => AIRTABLE_REC])))->toBe(['deleted' => true, 'record_id' => AIRTABLE_REC])
            ->and((new AirtableAddCommentNode)->execute($run, airtableConfig(['record_id' => AIRTABLE_REC, 'text' => 'Looks good'])))->toBe(['id' => 'com1', 'record_id' => AIRTABLE_REC, 'text' => 'Looks good', 'author' => 'ada@example.com', 'created_at' => '2026-03-01T10:00:00.000Z']);
    });

    it('says what Airtable said when it refuses', function (): void {
        fakeAirtable(['POST /'.AIRTABLE_BASE.'/Campaigns' => fn () => Http::response(['error' => ['type' => 'INVALID_VALUE_FOR_COLUMN', 'message' => 'Field "Budget" cannot accept the provided value']], 422)]);

        expect(fn (): array => (new AirtableCreateRecordNode)->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig(['fields' => '{"Budget": "lots"}'])))->toThrow(RuntimeException::class, 'Airtable error: Field "Budget" cannot accept the provided value (INVALID_VALUE_FOR_COLUMN).');
    });
});

describe('airtable dropdowns', function (): void {
    it('lists bases with the next page and the tables of a base', function (): void {
        fakeAirtable([
            'GET /meta/bases' => ['bases' => [['id' => AIRTABLE_BASE, 'name' => 'Marketing']], 'offset' => 'next1'],
            'GET /meta/bases/'.AIRTABLE_BASE.'/tables' => ['tables' => [['id' => 'tblAaa', 'name' => 'Campaigns']]],
        ]);
        $workspace = Workspace::factory()->create();
        $query = fn (array $config = []): NodeOptionsQuery => new NodeOptionsQuery($workspace, User::factory()->create(), $config, 'pat_test');
        $source = resolve(AirtableOptions::class);

        expect($source->load('airtable.bases', $query())->toArray())->toBe(['options' => [['value' => AIRTABLE_BASE, 'label' => 'Marketing']], 'next_cursor' => 'next1'])
            ->and($source->load('airtable.tables', $query(['base_id' => AIRTABLE_BASE]))->toArray()['options'])->toBe([['value' => 'tblAaa', 'label' => 'Campaigns']])
            ->and($source->load('airtable.tables', $query())->toArray()['options'])->toBe([]);
    });
});

/**
 * A published workflow whose first step is an Airtable record reader switched on
 * as a trigger, with its subscription synced against a faked Airtable.
 *
 * @param  array<string, mixed>  $nodeConfig
 * @param  array<string, mixed>  $routes
 */
function airtableTrigger(string $nodeType = 'airtable_list_new_records', array $nodeConfig = [], array $routes = [], bool $sync = true): Trigger
{
    Queue::fake([FireTriggerEventJob::class, PollTriggerJob::class]);
    fakeAirtable($routes);

    $workspace = Workspace::factory()->create();
    $workflow = appWorkflow($workspace);
    $credential = connectAccount('airtable', ['api_key' => 'pat_test'], $workspace);

    publishAppGraph($workflow, [
        'nodes' => [
            ['key' => 'start', 'type' => $nodeType, 'config' => ['credential_id' => $credential->id, 'activate' => true, 'base_id' => AIRTABLE_BASE, 'table' => 'Campaigns', ...$nodeConfig]],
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

describe('airtable triggers', function (): void {
    it('polls new records: a baseline first, then one run for each', function (): void {
        $trigger = airtableTrigger(sync: false);
        $poll = fn (array $ids) => fakeAirtable(['GET /'.AIRTABLE_BASE.'/Campaigns' => ['records' => array_map(fn (string $id): array => airtableRecord($id), $ids)]]);

        $poll(['recA']);
        pollNow(new PollTriggerJob($trigger));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll(['recC', 'recB', 'recA']);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['recB', 'recC']);
    });

    it('filters by creation or modification time in the formula, and fires again when a record\'s content changes', function (): void {
        fakeAirtable(['GET /'.AIRTABLE_BASE.'/Campaigns' => ['records' => [airtableRecord()]]]);
        $node = new AirtableListUpdatedRecordsNode;

        $node->execute(appContext('airtable', ['api_key' => 'pat_test']), airtableConfig());

        expect(implode('&', airtableQuery('GET /'.AIRTABLE_BASE.'/Campaigns')))->toContain("filterByFormula=IS_AFTER(LAST_MODIFIED_TIME(), '")
            ->and($node->triggerItemId(['id' => 'recA', 'fields' => ['Status' => 'Todo']]))->not->toBe($node->triggerItemId(['id' => 'recA', 'fields' => ['Status' => 'Done']]))
            ->and($node->triggerItemId(['id' => 'recA', 'fields' => ['Status' => 'Todo']]))->toBe($node->triggerItemId(['id' => 'recA', 'fields' => ['Status' => 'Todo']]));
    });
});

describe('airtable instant delivery', function (): void {
    it('creates a webhook on the base with a token URL, and starts a poll when a ping arrives', function (): void {
        $trigger = airtableTrigger(routes: ['POST /bases/'.AIRTABLE_BASE.'/webhooks' => ['id' => 'achWh1', 'macSecretBase64' => 'c2VjcmV0', 'expirationTime' => '2026-03-08T00:00:00.000Z']]);
        $watch = ProviderWatch::query()->sole();

        expect($watch->resource_key)->toBe(AIRTABLE_BASE)
            ->and($watch->external_id)->toBe('achWh1')
            ->and($trigger->subscription->status)->toBe(SubscriptionStatus::Active)
            ->and(airtableBody('POST /bases/'.AIRTABLE_BASE.'/webhooks'))->toBe(['notificationUrl' => url('/api/hooks/apps/airtable').'?token='.$watch->secret, 'specification' => ['options' => ['filters' => ['dataTypes' => ['tableData']]]]]);

        $ping = ['base' => ['id' => AIRTABLE_BASE], 'webhook' => ['id' => 'achWh1'], 'timestamp' => '2026-03-01T10:00:00.000Z'];
        test()->postJson('/api/hooks/apps/airtable?token='.$watch->secret, $ping)->assertOk();
        test()->postJson('/api/hooks/apps/airtable?token='.$watch->secret, $ping)->assertOk();

        Queue::assertPushed(PollTriggerJob::class, 1);
    });

    it('does not register without a base id', function (): void {
        $trigger = airtableTrigger(nodeConfig: ['base_id' => '{{ trigger.base }}'], routes: ['POST /bases/'.AIRTABLE_BASE.'/webhooks' => ['id' => 'x']]);

        expect($trigger->subscription)->toBeNull()->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('refuses a wrong or missing token and is closed while the switch is off', function (): void {
        airtableTrigger(routes: ['POST /bases/'.AIRTABLE_BASE.'/webhooks' => ['id' => 'achWh1']]);
        $watch = ProviderWatch::query()->sole();
        $ping = ['base' => ['id' => AIRTABLE_BASE], 'webhook' => ['id' => 'achWh1'], 'timestamp' => 't'];

        test()->postJson('/api/hooks/apps/airtable?token=nope', $ping)->assertUnauthorized();
        test()->postJson('/api/hooks/apps/airtable', $ping)->assertUnauthorized();
        config(['triggers.push.airtable.enabled' => false]);
        test()->postJson('/api/hooks/apps/airtable?token='.$watch->secret, $ping)->assertNotFound();

        Queue::assertNotPushed(PollTriggerJob::class);
    });

    it('says so when Airtable refuses the webhook, and drops the watch', function (): void {
        $trigger = airtableTrigger(routes: ['POST /bases/'.AIRTABLE_BASE.'/webhooks' => fn () => Http::response(['error' => ['type' => 'INVALID_PERMISSIONS_OR_MODEL_NOT_FOUND', 'message' => 'Invalid permissions']], 403)]);

        expect($trigger->subscription->status)->not->toBe(SubscriptionStatus::Active)->and(ProviderWatch::query()->count())->toBe(0);
    });

    it('refreshes the webhook, makes it again when it is gone, and removes it with the watch', function (): void {
        airtableTrigger(routes: ['POST /bases/'.AIRTABLE_BASE.'/webhooks' => ['id' => 'achWh1']]);
        $watch = ProviderWatch::query()->sole();
        $source = resolve(AirtableSource::class);

        fakeAirtable(['POST /bases/'.AIRTABLE_BASE.'/webhooks/achWh1/refresh' => ['expirationTime' => '2026-03-15T00:00:00.000Z']]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        Http::assertSentCount(1);
        expect($watch->fresh()->external_id)->toBe('achWh1');

        fakeAirtable(['POST /bases/'.AIRTABLE_BASE.'/webhooks/achWh1/refresh' => fn () => Http::response(['error' => ['type' => 'NOT_FOUND']], 404), 'POST /bases/'.AIRTABLE_BASE.'/webhooks' => ['id' => 'achWh2'], 'DELETE /bases/'.AIRTABLE_BASE.'/webhooks/achWh1' => []]);
        resolve(WatchManager::class)->renew($source, $watch->fresh());
        expect($watch->fresh()->external_id)->toBe('achWh2');

        fakeAirtable(['DELETE /bases/'.AIRTABLE_BASE.'/webhooks/achWh2' => []]);
        resolve(WatchManager::class)->remove($source, $watch->fresh());
        expect(ProviderWatch::query()->count())->toBe(0);
    });
});
