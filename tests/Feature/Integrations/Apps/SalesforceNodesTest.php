<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Jobs\Triggers\PollTriggerJob;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\Salesforce\Nodes\AbstractSalesforceNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceCreateLeadNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceCreateRecordNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceDeleteRecordNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceDescribeObjectNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceFindRecordNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceGetOrgNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceGetRecordNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceListChangedOpportunitiesNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceRunQueryNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceSearchNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceUpdateOpportunityNode;
use App\Services\Integrations\Apps\Salesforce\Nodes\SalesforceUpsertRecordNode;
use App\Services\Integrations\Apps\Salesforce\SalesforceOptions;
use App\Services\Integrations\Options\NodeOptionsQuery;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use App\Services\Triggers\Push\PushSources;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const SF_ID = '001Hn00001AbCdEFGH';

/**
 * A run with a connected Salesforce org in its workspace.
 *
 * @param  array<string, mixed>  $data
 */
function salesforceRun(array $data = []): NodeContext
{
    return appContext('salesforce', ['domain' => 'acme.my.salesforce.com', 'client_id' => 'cid', 'api_key' => 'csecret', ...$data]);
}

/**
 * Answer Salesforce: the login at the org's token endpoint, and the REST API on the
 * instance it names. A key is "METHOD /path" under /services/data/v62.0 (or a full
 * /services path); the value is the JSON body, or a closure returning a response. A
 * route nobody answers is an error, so a node that calls something unexpected fails.
 *
 * @param  array<string, mixed>  $routes
 */
function fakeSalesforce(array $routes, string $instance = 'https://acme.my.salesforce.com'): void
{
    Http::swap(new Factory);
    Http::fake(['*salesforce.com/*' => function (Request $request) use ($routes, $instance) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/services/oauth2/token') {
            return Http::response(['access_token' => 'sf-session', 'instance_url' => $instance, 'token_type' => 'Bearer']);
        }

        $key = $request->method().' '.preg_replace('~^/services/data/v62\.0~', '', $path);
        $route = array_key_exists($key, $routes) ? $key : collect(array_keys($routes))->first(fn (string $pattern): bool => Str::is($pattern, $key));

        if ($route === null) {
            return Http::response([['message' => "Nothing fakes {$key}", 'errorCode' => 'NOT_FOUND']], 404);
        }

        $answer = value($routes[$route], $request);

        return $answer instanceof PromiseInterface ? $answer : ($answer === null ? Http::response(null, 204) : Http::response($answer));
    }]);
}

/**
 * The request made to a route.
 */
function salesforceRequest(string $route): Request
{
    $found = array_values(array_filter(Http::recorded()->all(), fn (array $pair): bool => $pair[0]->method().' '.preg_replace('~^/services/data/v62\.0~', '', (string) parse_url($pair[0]->url(), PHP_URL_PATH)) === $route));

    expect($found)->toHaveCount(1);

    return $found[0][0];
}

/**
 * @return array<string, mixed>
 */
function salesforceBody(string $route): array
{
    return (array) json_decode(salesforceRequest($route)->body(), true);
}

/**
 * @return array<string, string>
 */
function salesforceQuery(string $route): array
{
    parse_str((string) parse_url(salesforceRequest($route)->url(), PHP_URL_QUERY), $query);

    return $query;
}

/**
 * @param  array<string, mixed>  $extra
 *
 * @return array<string, mixed>
 */
function salesforceRecord(string $type = 'Opportunity', string $id = SF_ID, array $extra = []): array
{
    return ['attributes' => ['type' => $type, 'url' => "/services/data/v62.0/sobjects/{$type}/{$id}"], 'Id' => $id, 'Name' => 'Acme annual plan', 'CreatedDate' => '2026-03-01T10:00:00.000+0000', 'SystemModstamp' => '2026-03-01T11:00:00.000+0000', ...$extra];
}

describe('salesforce nodes', function (): void {
    it('registers the nodes under the salesforce connector', function (): void {
        $registry = resolve(NodeRegistry::class);
        $types = array_filter(array_column($registry->descriptors(), 'type'), fn (string $type): bool => str_starts_with($type, 'salesforce_'));

        expect(count($types))->toBeGreaterThanOrEqual(33);

        foreach ($types as $type) {
            expect($registry->resolve($type))->toBeInstanceOf(AbstractSalesforceNode::class)->and(AsNode::of($registry->resolve($type)::class)?->category)->toBe('salesforce');
        }
    });

    it('logs in once with the client credentials and calls the instance Salesforce names', function (): void {
        fakeSalesforce(['GET /limits' => ['DailyApiRequests' => ['Max' => 15000, 'Remaining' => 14990]]], 'https://acme.my.salesforce.com');
        $run = salesforceRun();

        $first = (new SalesforceGetOrgNode)->execute($run, []);
        (new SalesforceGetOrgNode)->execute($run, []);

        expect($first)->toBe(['instance' => 'https://acme.my.salesforce.com', 'api_requests_max' => 15000, 'api_requests_left' => 14990]);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://acme.my.salesforce.com/services/oauth2/token' && $request['grant_type'] === 'client_credentials' && $request['client_id'] === 'cid' && $request['client_secret'] === 'csecret');
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/services/data/v62.0/limits') && $request->hasHeader('Authorization', 'Bearer sf-session'));
    });

    it('refuses a domain that is not Salesforce, an instance that is not Salesforce, and a login Salesforce refuses', function (): void {
        fakeSalesforce([]);

        expect(fn (): array => (new SalesforceGetOrgNode)->execute(salesforceRun(['domain' => 'evil.example.com']), []))->toThrow(InvalidArgumentException::class, 'My Domain')
            ->and(fn (): array => (new SalesforceGetOrgNode)->execute(salesforceRun(['domain' => 'acme.my.salesforce.com.evil.com']), []))->toThrow(InvalidArgumentException::class, 'My Domain')
            ->and(fn (): array => (new SalesforceGetOrgNode)->execute(salesforceRun(['client_id' => '']), []))->toThrow(InvalidArgumentException::class, 'client id and client secret');

        fakeSalesforce([], 'https://evil.example.com');

        expect(fn (): array => (new SalesforceGetOrgNode)->execute(salesforceRun(['client_id' => 'other']), []))->toThrow(RuntimeException::class, 'not Salesforce');

        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['error' => 'invalid_client', 'error_description' => 'invalid client credentials'], 400)]);

        expect(fn (): array => (new SalesforceGetOrgNode)->execute(salesforceRun(['client_id' => 'bad']), []))->toThrow(RuntimeException::class, 'Salesforce refused the login: invalid client credentials');
    });

    it('creates a lead from its fields and the JSON map', function (): void {
        fakeSalesforce(['POST /sobjects/Lead' => ['id' => '00QHn00000XyZaBCDE', 'success' => true, 'errors' => []]]);

        $output = (new SalesforceCreateLeadNode)->execute(salesforceRun(), ['last_name' => 'Lovelace', 'company' => 'Acme', 'email' => 'ada@example.com', 'owner_id' => '005Hn00000AbCdEFGH', 'fields' => '{"Industry": "Retail", "Region__c": "EMEA"}']);

        expect($output)->toBe(['id' => '00QHn00000XyZaBCDE', 'object' => 'Lead', 'success' => true])
            ->and(salesforceBody('POST /sobjects/Lead'))->toBe(['Industry' => 'Retail', 'Region__c' => 'EMEA', 'LastName' => 'Lovelace', 'Company' => 'Acme', 'Email' => 'ada@example.com', 'OwnerId' => '005Hn00000AbCdEFGH']);
    });

    it('checks object, field and record names before calling Salesforce', function (): void {
        fakeSalesforce([]);
        $run = salesforceRun();

        expect(fn (): array => (new SalesforceCreateRecordNode)->execute($run, ['object' => 'Lead/../User', 'fields' => '{"A": 1}']))->toThrow(InvalidArgumentException::class, 'must be an API name')
            ->and(fn (): array => (new SalesforceCreateRecordNode)->execute($run, ['object' => 'Lead', 'fields' => '{"A b": 1}']))->toThrow(InvalidArgumentException::class, 'must be an API name')
            ->and(fn (): array => (new SalesforceCreateRecordNode)->execute($run, ['object' => 'Lead', 'fields' => '{}']))->toThrow(InvalidArgumentException::class, 'at least one field')
            ->and(fn (): array => (new SalesforceUpdateOpportunityNode)->execute($run, ['record_id' => '006/../x', 'stage' => 'Won']))->toThrow(InvalidArgumentException::class, 'not a Salesforce id')
            ->and(fn (): array => (new SalesforceUpdateOpportunityNode)->execute($run, ['record_id' => SF_ID]))->toThrow(InvalidArgumentException::class, 'Change at least one field')
            ->and(fn (): array => (new SalesforceDeleteRecordNode)->execute($run, ['object' => 'Lead', 'record_id' => '']))->toThrow(InvalidArgumentException::class, 'The record is required');
    });

    it('updates an opportunity by PATCH, with the amount as a number', function (): void {
        fakeSalesforce(['PATCH /sobjects/Opportunity/'.SF_ID => null]);

        $output = (new SalesforceUpdateOpportunityNode)->execute(salesforceRun(), ['record_id' => SF_ID, 'stage' => 'Closed Won', 'amount' => '4800']);

        expect($output)->toBe(['updated' => true, 'id' => SF_ID, 'object' => 'Opportunity'])
            ->and(salesforceBody('PATCH /sobjects/Opportunity/'.SF_ID))->toBe(['Amount' => 4800, 'StageName' => 'Closed Won']);
    });

    it('runs a SOQL query across pages, and only a SELECT', function (): void {
        fakeSalesforce([
            'GET /query' => ['records' => [salesforceRecord('Account', '001Hn00001AaAaAaAa'), salesforceRecord('Account', '001Hn00001BbBbBbBb')], 'done' => false, 'nextRecordsUrl' => '/services/data/v62.0/query/01gNEXT-2000'],
            'GET /query/01gNEXT-2000' => ['records' => [salesforceRecord('Account', '001Hn00001CcCcCcCc')], 'done' => true],
        ]);
        $node = new SalesforceRunQueryNode;
        $run = salesforceRun();

        $output = $node->execute($run, ['query' => 'SELECT Id, Name FROM Account', 'limit' => 100]);

        expect($output['count'])->toBe(3)->and($output['records'][0])->toMatchArray(['id' => '001Hn00001AaAaAaAa', 'object' => 'Account'])
            ->and((array) $output['records'][0]['fields'])->toBe(['Id' => '001Hn00001AaAaAaAa', 'Name' => 'Acme annual plan', 'CreatedDate' => '2026-03-01T10:00:00.000+0000', 'SystemModstamp' => '2026-03-01T11:00:00.000+0000'])
            ->and(fn (): array => $node->execute($run, ['query' => 'DELETE FROM Account']))->toThrow(InvalidArgumentException::class, 'must start with SELECT');
    });

    it('follows a paging link only inside the data API', function (): void {
        fakeSalesforce(['GET /query' => ['records' => [salesforceRecord()], 'done' => false, 'nextRecordsUrl' => 'https://evil.example.com/steal']]);

        $output = (new SalesforceRunQueryNode)->execute(salesforceRun(), ['query' => 'SELECT Id FROM Account', 'limit' => 100]);

        expect($output['count'])->toBe(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'evil.example.com'));
    });

    it('finds a record by a field, quoting the value so it can\'t change the query', function (): void {
        fakeSalesforce(['GET /query' => ['records' => [salesforceRecord('Contact', '003Hn00001AbCdEFGH')]]]);
        $run = salesforceRun();

        $found = (new SalesforceFindRecordNode)->execute($run, ['object' => 'Contact', 'field' => 'Email', 'value' => "o'brien' OR Name != '", 'read_fields' => ['Department']]);

        expect($found['found'])->toBeTrue()->and($found['id'])->toBe('003Hn00001AbCdEFGH')
            ->and(salesforceQuery('GET /query')['q'])->toBe("SELECT Id, FirstName, LastName, Email, Phone, Title, AccountId, OwnerId, CreatedDate, SystemModstamp, Department FROM Contact WHERE Email = 'o\\'brien\\' OR Name != \\'' ORDER BY CreatedDate DESC LIMIT 1")
            ->and(fn (): array => (new SalesforceFindRecordNode)->execute($run, ['object' => 'Contact', 'field' => 'Email = 1 OR Name', 'value' => 'a']))->toThrow(InvalidArgumentException::class, 'The field must be an API name');

        fakeSalesforce(['GET /query' => ['records' => []]]);

        expect((new SalesforceFindRecordNode)->execute($run, ['object' => 'Contact', 'field' => 'Email', 'value' => 'none']))->toBe(['found' => false]);
    });

    it('reads a record by id and says when it is not there', function (): void {
        fakeSalesforce(['GET /sobjects/Account/'.SF_ID => salesforceRecord('Account'), 'GET /sobjects/Account/001Hn00001ZzZzZzZz' => fn () => Http::response([['message' => 'The requested resource does not exist', 'errorCode' => 'NOT_FOUND']], 404)]);
        $run = salesforceRun();

        expect((new SalesforceGetRecordNode)->execute($run, ['object' => 'Account', 'record_id' => SF_ID, 'read_fields' => ['Name']]))->toMatchArray(['found' => true, 'id' => SF_ID, 'object' => 'Account'])
            ->and((new SalesforceGetRecordNode)->execute($run, ['object' => 'Account', 'record_id' => '001Hn00001ZzZzZzZz']))->toBe(['found' => false, 'id' => '001Hn00001ZzZzZzZz']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'fields=Name'));
    });

    it('creates or updates by an external id and says which', function (): void {
        fakeSalesforce(['PATCH /sobjects/Account/External_Id__c/ACME-1' => fn () => Http::response(['id' => SF_ID, 'success' => true, 'created' => true], 201)]);
        $node = new SalesforceUpsertRecordNode;

        $output = $node->execute(salesforceRun(), ['object' => 'Account', 'external_field' => 'External_Id__c', 'external_value' => 'ACME-1', 'fields' => '{"Name": "Acme"}']);

        expect($output)->toBe(['created' => true, 'id' => SF_ID, 'object' => 'Account'])->and(salesforceBody('PATCH /sobjects/Account/External_Id__c/ACME-1'))->toBe(['Name' => 'Acme']);

        fakeSalesforce(['PATCH /sobjects/Account/External_Id__c/ACME-1' => null]);

        expect($node->execute(salesforceRun(['client_id' => 'cid2']), ['object' => 'Account', 'external_field' => 'External_Id__c', 'external_value' => 'ACME-1', 'fields' => '{"Name": "Acme"}'])['created'])->toBeFalse();
    });

    it('searches with SOSL, escaping its special characters', function (): void {
        fakeSalesforce(['GET /search' => ['searchRecords' => [salesforceRecord('Contact', '003Hn00001AbCdEFGH')]]]);

        $output = (new SalesforceSearchNode)->execute(salesforceRun(), ['term' => 'acme {inc} (eu)', 'objects' => ['Contact', 'Account'], 'limit' => 5]);

        expect($output['count'])->toBe(1)
            ->and(salesforceQuery('GET /search')['q'])->toBe('FIND {acme \\{inc\\} \\(eu\\)} IN ALL FIELDS RETURNING Contact(Id,FirstName,LastName,Email,Phone,Title LIMIT 5), Account(Id,Name,Website,Industry,Phone,Type LIMIT 5)');
    });

    it('describes an object and deletes a record', function (): void {
        fakeSalesforce([
            'GET /sobjects/Opportunity/describe' => ['name' => 'Opportunity', 'label' => 'Opportunity', 'fields' => [['name' => 'StageName', 'label' => 'Stage', 'type' => 'picklist', 'nillable' => false, 'createable' => true, 'defaultedOnCreate' => false, 'picklistValues' => [['value' => 'Prospecting', 'active' => true], ['value' => 'Old', 'active' => false]]]]],
            'DELETE /sobjects/Lead/'.SF_ID => null,
        ]);
        $run = salesforceRun();

        $described = (new SalesforceDescribeObjectNode)->execute($run, ['object' => 'Opportunity']);

        expect($described['fields'][0])->toBe(['name' => 'StageName', 'label' => 'Stage', 'type' => 'picklist', 'required' => true, 'values' => ['Prospecting']])
            ->and((new SalesforceDeleteRecordNode)->execute($run, ['object' => 'Lead', 'record_id' => SF_ID]))->toBe(['deleted' => true, 'id' => SF_ID, 'object' => 'Lead']);
    });

    it('says what Salesforce said when it refuses', function (): void {
        fakeSalesforce(['POST /sobjects/Lead' => fn () => Http::response([['message' => 'Required fields are missing: [Company]', 'errorCode' => 'REQUIRED_FIELD_MISSING', 'fields' => ['Company']]], 400)]);

        expect(fn (): array => (new SalesforceCreateLeadNode)->execute(salesforceRun(), ['last_name' => 'Lovelace']))->toThrow(RuntimeException::class, 'Salesforce error: Required fields are missing: [Company] (REQUIRED_FIELD_MISSING).');
    });
});

describe('salesforce dropdowns', function (): void {
    it('lists the objects you can create and the active users', function (): void {
        fakeSalesforce([
            'GET /sobjects' => ['sobjects' => [['name' => 'Account', 'label' => 'Account', 'createable' => true, 'queryable' => true], ['name' => 'Invoice__c', 'label' => 'Invoice', 'custom' => true, 'createable' => true, 'queryable' => true], ['name' => 'AccountHistory', 'label' => 'History', 'createable' => false, 'queryable' => true]]],
            'GET /query' => ['records' => [['Id' => '005Hn00000AbCdEFGH', 'Name' => 'Ada Lovelace', 'Email' => 'ada@acme.com']]],
        ]);
        $workspace = Workspace::factory()->create();
        $query = new NodeOptionsQuery($workspace, User::factory()->create(), [], 'csecret', credentialData: ['domain' => 'acme.my.salesforce.com', 'client_id' => 'cid', 'api_key' => 'csecret']);
        $source = resolve(SalesforceOptions::class);

        expect($source->load('salesforce.objects', $query)->toArray()['options'])->toBe([['value' => 'Account', 'label' => 'Account'], ['value' => 'Invoice__c', 'label' => 'Invoice', 'description' => 'Custom']])
            ->and($source->load('salesforce.users', $query)->toArray()['options'])->toBe([['value' => '005Hn00000AbCdEFGH', 'label' => 'Ada Lovelace', 'description' => 'ada@acme.com']]);
    });
});

describe('salesforce triggers', function (): void {
    it('polls changed opportunities by SystemModstamp: a baseline first, then one run for each change', function (): void {
        Queue::fake([FireTriggerEventJob::class]);
        $workspace = Workspace::factory()->create();
        $owner = $workspace->owner;
        $workflow = appWorkflow($workspace);
        $credential = connectAccount('salesforce', ['domain' => 'acme.my.salesforce.com', 'client_id' => 'cid', 'api_key' => 'csecret'], $workspace);

        publishAppGraph($workflow, [
            'nodes' => [
                ['key' => 'start', 'type' => 'salesforce_list_changed_opportunities', 'config' => ['credential_id' => $credential->id, 'activate' => true]],
                ['key' => 'next', 'type' => 'transform', 'config' => ['mapping' => []]],
            ],
            'edges' => [['from' => 'start', 'to' => 'next']],
        ]);

        $trigger = Trigger::query()->where('target_id', $workflow->id)->where('trigger_node_key', 'start')->firstOrFail();
        $poll = fn (array $records) => fakeSalesforce(['GET /query' => ['records' => $records]]);

        $poll([salesforceRecord('Opportunity', '006Hn00001AaAaAaAa')]);
        pollNow(new PollTriggerJob($trigger));
        expect($trigger->events()->where('status', 'queued')->count())->toBe(0);

        $poll([
            salesforceRecord('Opportunity', '006Hn00001AaAaAaAa', ['SystemModstamp' => '2026-03-01T12:00:00.000+0000']),
            salesforceRecord('Opportunity', '006Hn00001BbBbBbBb'),
            salesforceRecord('Opportunity', '006Hn00001AaAaAaAa'),
        ]);
        pollNow(new PollTriggerJob($trigger->fresh()));

        expect($trigger->events()->where('status', 'queued')->get()->pluck('payload.id')->sort()->values()->all())->toBe(['006Hn00001AaAaAaAa', '006Hn00001BbBbBbBb'])
            ->and(salesforceQuery('GET /query')['q'])->toContain('FROM Opportunity WHERE SystemModstamp >= ')->toContain('ORDER BY SystemModstamp DESC');
    });

    it('makes every change its own event and has no push', function (): void {
        $node = new SalesforceListChangedOpportunitiesNode;

        expect($node->triggerItemId(['id' => 'x', 'updated_at' => 'a']))->not->toBe($node->triggerItemId(['id' => 'x', 'updated_at' => 'b']))
            ->and(resolve(PushSources::class)->source('salesforce'))->toBeNull();
    });
});
