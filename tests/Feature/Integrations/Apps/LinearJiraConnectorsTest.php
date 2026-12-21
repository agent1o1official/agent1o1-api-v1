<?php

declare(strict_types=1);

use App\Actions\Integrations\CompleteOAuthConnection;
use App\Actions\Integrations\StartOAuthConnection;
use App\Enums\Integrations\ConnectorAuthType;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\NodeCategory;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\AccountChecker;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * An account of the connector, holding a token.
 */
function testAccount(string $key): ConnectorCredential
{
    $workspace = Workspace::factory()->create();

    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => Connector::query()->where('key', $key)->sole()->id,
        'created_by' => $workspace->owner_id,
        'name' => 'Main',
        'data' => ['access_token' => 'tok'],
    ]);
}

/**
 * Start connecting the connector and get the state the app sends back.
 *
 * @return array{0: Workspace, 1: string, 2: string}
 */
function startLinearJiraOAuth(string $key): array
{
    $workspace = Workspace::factory()->create();
    $started = resolve(StartOAuthConnection::class)->handle($workspace, $workspace->owner, Connector::query()->where('key', $key)->sole(), ucfirst($key), 'https://app.test/cb', ConnectorCredentialScope::Team);

    return [$workspace, $started['authorize_url'], $started['state']];
}

it('seeds the linear and jira connectors and node categories', function (): void {
    syncSetup('connectors', 'app-node-categories');

    $linear = Connector::query()->where('key', 'linear')->firstOrFail();
    $jira = Connector::query()->where('key', 'jira')->firstOrFail();

    expect($linear->auth_type)->toBe(ConnectorAuthType::OAuth2)
        ->and($linear->oauth)->toMatchArray([
            'authorize_url' => 'https://linear.app/oauth/authorize',
            'token_url' => 'https://api.linear.app/oauth/token',
            'scope_separator' => ',',
            'scopes' => ['read', 'write', 'issues:create', 'comments:create'],
        ])
        ->and($jira->auth_type)->toBe(ConnectorAuthType::OAuth2)
        ->and($jira->oauth)->toMatchArray([
            'authorize_url' => 'https://auth.atlassian.com/authorize',
            'token_url' => 'https://auth.atlassian.com/oauth/token',
            'token_auth' => 'json',
            'authorize_params' => ['audience' => 'api.atlassian.com', 'prompt' => 'consent'],
        ])
        ->and($jira->oauth['scopes'])->toContain('offline_access', 'read:jira-work', 'write:jira-work', 'read:servicedesk-request')
        ->and(NodeCategory::query()->whereIn('slug', ['linear', 'jira'])->where('kind', 'app')->count())->toBe(2);
});

it('has a connector and a category for every connected node of both families', function (): void {
    syncSetup('connectors', 'app-node-categories');

    $categories = collect(resolve(NodeRegistry::class)->descriptors())
        ->filter(fn ($node): bool => $node->requiresConnector)
        ->map(fn ($node): string => $node->category)
        ->filter(fn (string $category): bool => in_array($category, ['linear', 'jira'], true))
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($categories)->toBe(['jira', 'linear']);
});

it('is off until its client credentials are set', function (): void {
    syncSetup('connectors');

    config(['connectors.linear.client_id' => null, 'connectors.jira.client_id' => 'x', 'connectors.jira.client_secret' => 'y']);

    expect(Connector::query()->where('key', 'linear')->firstOrFail()->isConfigured())->toBeFalse()
        ->and(Connector::query()->where('key', 'jira')->firstOrFail()->isConfigured())->toBeTrue();
});

it('sends the person to linear with comma-separated scopes', function (): void {
    syncSetup('connectors');
    config(['connectors.linear.client_id' => 'lin-id', 'connectors.linear.client_secret' => 'lin-secret']);

    [, $url] = startLinearJiraOAuth('linear');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://linear.app/oauth/authorize?')
        ->and($query)->toMatchArray(['client_id' => 'lin-id', 'response_type' => 'code', 'scope' => 'read,write,issues:create,comments:create']);
});

it('sends the person to atlassian with the audience and a consent screen', function (): void {
    syncSetup('connectors');
    config(['connectors.jira.client_id' => 'atl-id', 'connectors.jira.client_secret' => 'atl-secret']);

    [, $url] = startLinearJiraOAuth('jira');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://auth.atlassian.com/authorize?')
        ->and($query)->toMatchArray(['audience' => 'api.atlassian.com', 'prompt' => 'consent', 'client_id' => 'atl-id', 'response_type' => 'code'])
        ->and(explode(' ', (string) $query['scope']))->toContain('offline_access', 'read:jira-work');
});

it('trades the code for atlassian tokens with a JSON body, and refreshes the same way', function (): void {
    syncSetup('connectors');
    config(['connectors.jira.client_id' => 'atl-id', 'connectors.jira.client_secret' => 'atl-secret']);

    Http::fake(['auth.atlassian.com/oauth/token' => Http::sequence()
        ->push(['access_token' => 'atl-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600, 'scope' => 'read:jira-work', 'token_type' => 'Bearer'])
        ->push(['access_token' => 'atl-2', 'refresh_token' => 'rt-2', 'expires_in' => 3600])]);

    [$workspace, , $state] = startLinearJiraOAuth('jira');

    $credential = resolve(CompleteOAuthConnection::class)->handle($workspace->owner, $state, 'code-1');
    $firstTokens = $credential->data;
    $refreshed = resolve(CredentialTokens::class)->refresh($credential, force: true);

    expect($firstTokens)->toMatchArray(['access_token' => 'atl-1', 'refresh_token' => 'rt-1'])
        ->and($refreshed->data)->toMatchArray(['access_token' => 'atl-2', 'refresh_token' => 'rt-2']);

    $sent = collect(Http::recorded()->all())
        ->map(fn (array $pair): Request => $pair[0])
        ->filter(fn (Request $request): bool => $request->url() === 'https://auth.atlassian.com/oauth/token')
        ->values();

    expect($sent[0]->isJson())->toBeTrue()
        ->and($sent[0]->data())->toBe(['client_id' => 'atl-id', 'client_secret' => 'atl-secret', 'code' => 'code-1', 'redirect_uri' => 'https://app.test/cb', 'grant_type' => 'authorization_code'])
        ->and($sent[1]->data())->toBe(['client_id' => 'atl-id', 'client_secret' => 'atl-secret', 'refresh_token' => 'rt-1', 'grant_type' => 'refresh_token']);
});

it('still trades the other connectors\' codes in a form body', function (): void {
    syncSetup('connectors');
    config(['connectors.linear.client_id' => 'lin-id', 'connectors.linear.client_secret' => 'lin-secret']);

    Http::fake(['api.linear.app/oauth/token' => Http::response(['access_token' => 'lin-1', 'token_type' => 'Bearer', 'expires_in' => 86399])]);
    [$workspace, , $state] = startLinearJiraOAuth('linear');

    resolve(CompleteOAuthConnection::class)->handle($workspace->owner, $state, 'code-1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.linear.app/oauth/token'
        && $request->isForm()
        && $request->data() === ['client_id' => 'lin-id', 'client_secret' => 'lin-secret', 'code' => 'code-1', 'redirect_uri' => 'https://app.test/cb', 'grant_type' => 'authorization_code']);
});

describe('checking a connection', function (): void {
    beforeEach(fn () => syncSetup('connectors'));

    it('asks Linear who the token belongs to', function (): void {
        Http::fake(['api.linear.app/graphql' => Http::response(['data' => ['viewer' => ['name' => 'Ada', 'email' => 'ada@acme.com']]])]);

        expect(resolve(AccountChecker::class)->check(testAccount('linear'))->toArray())->toMatchArray(['ok' => true, 'account' => 'ada@acme.com']);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer tok') && str_contains((string) $request['query'], 'viewer'));
    });

    it('treats a Linear 200 with errors as a rejected token', function (): void {
        Http::fake(['api.linear.app/graphql' => Http::response(['errors' => [['message' => 'Authentication required']]])]);

        expect(resolve(AccountChecker::class)->check(testAccount('linear'))->toArray())->toMatchArray(['ok' => false]);
    });

    it('lists the Jira sites the Atlassian account can open', function (): void {
        Http::fake(['api.atlassian.com/oauth/token/accessible-resources' => Http::response([['id' => 'c1', 'name' => 'acme'], ['id' => 'c2', 'name' => 'beta']])]);

        expect(resolve(AccountChecker::class)->check(testAccount('jira'))->toArray())->toMatchArray(['ok' => true, 'account' => 'acme, beta']);
    });

    it('fails an Atlassian account that has no Jira site, or a rejected one', function (): void {
        Http::fake(['api.atlassian.com/oauth/token/accessible-resources' => Http::response([])]);
        expect(resolve(AccountChecker::class)->check(testAccount('jira'))->toArray())->toMatchArray(['ok' => false]);

        Http::swap(new Factory);
        Http::fake(['api.atlassian.com/oauth/token/accessible-resources' => Http::response(['message' => 'Unauthorized'], 401)]);
        expect(resolve(AccountChecker::class)->check(testAccount('jira'))->ok)->toBeFalse();
    });
});
