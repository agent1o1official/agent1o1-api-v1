<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Apps\GoogleContacts\Nodes\GoogleContactsListContactsNode;
use App\Services\Integrations\Apps\GoogleContacts\Nodes\GoogleContactsListUpdatedContactsNode;
use App\Services\Integrations\Registry\AsNode;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    syncSetup('connectors');
    $this->workspace = Workspace::factory()->create();
    ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => Connector::query()->where('key', 'google_contacts')->sole()->id,
        'name' => 'Main',
        'data' => ['access_token' => 'ya29-test'],
    ]);
});

/**
 * Run a Google Contacts node with the workspace's connected account.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, mixed>
 */
function runGoogleContactsNode(string $type, array $config = []): array
{
    return resolve(NodeRegistry::class)->resolve($type)->execute(new NodeContext(test()->workspace->id), $config);
}

const ADA_PERSON = [
    'resourceName' => 'people/c1',
    'etag' => 'e1',
    'names' => [['displayName' => 'Ada Lovelace', 'givenName' => 'Ada', 'familyName' => 'Lovelace']],
    'emailAddresses' => [['value' => 'ada@example.com'], ['value' => 'ada@work.example']],
    'phoneNumbers' => [['value' => '+44 20']],
    'organizations' => [['name' => 'Analytical Engines', 'title' => 'Programmer']],
    'biographies' => [['value' => 'First programmer']],
];

const ADA_CONTACT = [
    'resource_name' => 'people/c1',
    'etag' => 'e1',
    'name' => 'Ada Lovelace',
    'first_name' => 'Ada',
    'last_name' => 'Lovelace',
    'email' => 'ada@example.com',
    'emails' => ['ada@example.com', 'ada@work.example'],
    'phone' => '+44 20',
    'phones' => ['+44 20'],
    'company' => 'Analytical Engines',
    'job_title' => 'Programmer',
    'notes' => 'First programmer',
];

it('registers every google contacts node under the google_contacts category', function (): void {
    foreach (['list_contacts', 'search_contacts', 'get_contact', 'create_contact', 'update_contact', 'delete_contact'] as $suffix) {
        expect(AsNode::of(resolve(NodeRegistry::class)->resolve("google_contacts_{$suffix}")::class)?->category)->toBe('google_contacts');
    }
});

it('lists contacts in a flat shape, most recently changed first', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response(['connections' => [ADA_PERSON], 'totalPeople' => 1])]);

    $output = runGoogleContactsNode('google_contacts_list_contacts', ['max_results' => 5]);

    expect($output)->toBe(['contacts' => [ADA_CONTACT], 'total' => 1]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v1/people/me/connections')
        && $request->hasHeader('Authorization', 'Bearer ya29-test')
        && str_contains($request->url(), 'sortOrder=LAST_MODIFIED_DESCENDING')
        && str_contains($request->url(), 'pageSize=5'));
});

it('works as a new contact trigger keyed by resource name', function (): void {
    $node = resolve(GoogleContactsListContactsNode::class);

    expect($node->triggerItems(['contacts' => [ADA_CONTACT]], []))->toHaveCount(1)
        ->and($node->triggerItemId(ADA_CONTACT))->toBe('people/c1')
        ->and($node->triggerListsNewestFirst())->toBeTrue();
});

it('searches contacts', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response(['results' => [['person' => ADA_PERSON]]])]);

    $output = runGoogleContactsNode('google_contacts_search_contacts', ['query' => 'ada']);

    expect($output['contacts'][0]['email'])->toBe('ada@example.com');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/people:searchContacts') && str_contains($request->url(), 'query=ada'));
});

it('returns an empty list when a search finds nobody', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response([])]);

    expect(runGoogleContactsNode('google_contacts_search_contacts', ['query' => 'nobody']))->toBe(['contacts' => []]);
});

it('reads one contact', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response(ADA_PERSON)]);

    $output = runGoogleContactsNode('google_contacts_get_contact', ['resource_name' => 'people/c1']);

    expect($output)->toBe(ADA_CONTACT);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v1/people/c1?personFields='));
});

it('refuses a contact id that is not a person', function (string $id): void {
    Http::fake();

    runGoogleContactsNode('google_contacts_get_contact', ['resource_name' => $id]);
})->with(['c1', 'people/', 'people/c1/../../x', 'otherContacts/c1', 'people/c1?x=1'])->throws(InvalidArgumentException::class, 'must look like people/');

it('creates a contact from the filled-in fields only', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response(ADA_PERSON)]);

    runGoogleContactsNode('google_contacts_create_contact', [
        'first_name' => 'Ada', 'last_name' => '', 'email' => 'ada@example.com', 'company' => 'Analytical Engines', 'notes' => 'First programmer',
    ]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/people:createContact?personFields=')
        && $request->data() === [
            'names' => [['givenName' => 'Ada']],
            'emailAddresses' => [['value' => 'ada@example.com']],
            'organizations' => [['name' => 'Analytical Engines']],
            'biographies' => [['value' => 'First programmer', 'contentType' => 'TEXT_PLAIN']],
        ]);
});

it('refuses to create an empty contact', function (): void {
    Http::fake();

    runGoogleContactsNode('google_contacts_create_contact', ['first_name' => ' ']);
})->throws(InvalidArgumentException::class, 'at least a name');

it('updates only the changed fields with the current etag', function (): void {
    Http::fake([
        'people.googleapis.com/v1/people/c1?personFields=metadata' => Http::response(['resourceName' => 'people/c1', 'etag' => 'fresh']),
        'people.googleapis.com/*' => Http::response(ADA_PERSON),
    ]);

    runGoogleContactsNode('google_contacts_update_contact', ['resource_name' => 'people/c1', 'phone' => '+1 555', 'job_title' => 'Founder']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
        && str_contains($request->url(), '/people/c1:updateContact?updatePersonFields=phoneNumbers%2Corganizations')
        && $request['etag'] === 'fresh'
        && $request['phoneNumbers'] === [['value' => '+1 555']]
        && $request['organizations'] === [['title' => 'Founder']]);
});

it('refuses an update that changes nothing', function (): void {
    Http::fake();

    runGoogleContactsNode('google_contacts_update_contact', ['resource_name' => 'people/c1']);
})->throws(InvalidArgumentException::class, 'at least one field');

it('deletes a contact', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response([])]);

    $output = runGoogleContactsNode('google_contacts_delete_contact', ['resource_name' => 'people/c1']);

    expect($output)->toBe(['deleted' => true, 'resource_name' => 'people/c1']);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/v1/people/c1:deleteContact'));
});

it('triggers when a contact is added or edited, because each edit gives it a new etag', function (): void {
    Http::fake(['people.googleapis.com/*' => Http::response(['connections' => [ADA_PERSON]])]);
    $node = resolve(GoogleContactsListUpdatedContactsNode::class);

    $output = runGoogleContactsNode('google_contacts_list_updated_contacts', ['max_results' => 5]);

    expect($node->triggerItems($output, []))->toHaveCount(1)
        ->and($node->triggerItemId($output['contacts'][0]))->toBe('people/c1:e1')
        ->and($node->triggerItemId([...$output['contacts'][0], 'etag' => 'e2']))->toBe('people/c1:e2')
        ->and($node->triggerItemId(['resource_name' => 'people/c1']))->toBe('')
        ->and($node->triggerListsNewestFirst())->toBeTrue()
        ->and($node->triggerName())->toBe('Google Contacts: Contact added or updated');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sortOrder=LAST_MODIFIED_DESCENDING') && str_contains($request->url(), 'pageSize=5'));
});

it('needs a connected account', function (): void {
    ConnectorCredential::query()->delete();

    runGoogleContactsNode('google_contacts_list_contacts');
})->throws(ConnectorFailed::class, 'Connect a Google Contacts account');
