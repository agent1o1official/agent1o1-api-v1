<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ConnectorAuthType;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Jobs\Integrations\RefreshConnectedAccountJob;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Notifications\Integrations\AccountNeedsReconnect;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('app.frontend_url', 'https://beta.example.test');
    config()->set('connectors.gmail', ['client_id' => 'cid', 'client_secret' => 'secret']);
    $this->workspace = Workspace::factory()->create();
    $this->gmail = Connector::factory()->oauth()->create(['key' => 'gmail', 'oauth' => ['authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token_url' => 'https://oauth2.googleapis.com/token', 'scopes' => ['x'], 'authorize_params' => ['access_type' => 'offline', 'prompt' => 'consent']]]);
    $this->tokens = resolve(CredentialTokens::class);
});

/**
 * Connect a Gmail account whose token runs out in an hour unless told otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function gmailAccount(object $test, array $attributes = []): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $test->workspace->id,
        'connector_id' => $test->gmail->id,
        'name' => 'Inbox',
        'data' => ['access_token' => 'old-token', 'refresh_token' => 'refresh-1'],
        'expires_at' => now()->addHour(),
        ...$attributes,
    ]);
}

it('uses a token that is still valid without renewing it', function (): void {
    expect($this->tokens->accessToken(gmailAccount($this)))->toBe('old-token');

    Http::assertNothingSent();
});

it('renews a token that has run out, keeping the refresh token and asking for json', function (): void {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600])]);
    $credential = gmailAccount($this, ['expires_at' => now()->subMinutes(30)]);

    expect($this->tokens->accessToken($credential))->toBe('new-token')
        ->and($credential->fresh()?->data)->toMatchArray(['access_token' => 'new-token', 'refresh_token' => 'refresh-1'])
        ->and($credential->fresh()?->isExpired())->toBeFalse();
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Accept', 'application/json'));
});

it('renews an account in the background job even while its token still works', function (): void {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh', 'expires_in' => 3600])]);
    $credential = gmailAccount($this);

    dispatch_sync(new RefreshConnectedAccountJob($credential->id));

    expect($credential->fresh()?->data)->toMatchArray(['access_token' => 'fresh', 'refresh_token' => 'refresh-1']);
});

it('tells the workspace admins and keeps the old tokens when the app refuses a renewal', function (): void {
    Notification::fake();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    $credential = gmailAccount($this, ['expires_at' => now()->addSeconds(30)]);

    expect($this->tokens->accessToken($credential))->toBe('old-token')
        ->and($credential->fresh()?->data)->toMatchArray(['access_token' => 'old-token', 'refresh_token' => 'refresh-1'])
        ->and($credential->fresh()?->canRefresh())->toBeFalse();
    Notification::assertSentTo($this->workspace->owner, AccountNeedsReconnect::class);
    Http::assertSentCount(1);
});

it('does not flag the account when the app refuses our own client secret', function (): void {
    Notification::fake();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_client'], 401)]);
    $credential = gmailAccount($this, ['expires_at' => now()->addSeconds(30)]);

    expect($this->tokens->accessToken($credential))->toBe('old-token')
        ->and($credential->fresh()?->canRefresh())->toBeTrue();
    Notification::assertNothingSent();
});

it('keeps a still-valid token when the app cannot be reached', function (): void {
    Http::fake(['oauth2.googleapis.com/token' => fn (): never => throw new ConnectionException('timeout')]);

    expect($this->tokens->accessToken(gmailAccount($this, ['expires_at' => now()->addSeconds(30)])))->toBe('old-token');
});

it('asks for a reconnect when a token ran out and has nothing to renew it with', function (): void {
    $credential = gmailAccount($this, ['data' => ['access_token' => 'old-token'], 'expires_at' => now()->subMinute()]);

    expect(fn (): string => $this->tokens->accessToken($credential))->toThrow(ConnectorFailed::class, 'needs to be reconnected');
});

it('gives app steps a renewed token', function (): void {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600]),
        'gmail.googleapis.com/*' => Http::response(['messages' => []]),
    ]);
    $credential = gmailAccount($this, ['expires_at' => now()->subHour()]);

    resolve(NodeRegistry::class)->resolve('gmail_list_messages')->execute(new NodeContext($this->workspace->id), ['credential_id' => $credential->id]);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'gmail.googleapis.com') && $request->hasHeader('Authorization', 'Bearer new-token'));
});

it('queues renewals only for tokens that can be renewed', function (): void {
    Queue::fake();
    $soon = gmailAccount($this, ['expires_at' => now()->addMinutes(5)]);
    gmailAccount($this, ['data' => ['access_token' => 'b'], 'expires_at' => now()->addMinutes(5)]);
    gmailAccount($this, ['data' => ['access_token' => 'c', 'refresh_token' => 'r', 'refresh_rejected_at' => now()->toIso8601String()], 'expires_at' => now()->addMinutes(5)]);

    $this->artisan('connectors:refresh-expiring')->assertSuccessful();

    Queue::assertPushed(RefreshConnectedAccountJob::class, 1);
    Queue::assertPushed(RefreshConnectedAccountJob::class, fn (RefreshConnectedAccountJob $job): bool => $job->credentialId === $soon->id);
});

it('asks google for offline access so its accounts can be renewed', function (): void {
    Passport::actingAs($this->workspace->owner);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate", [
        'connector_id' => $this->gmail->id, 'name' => 'Mine', 'redirect_uri' => 'https://beta.example.test/oauth/apps',
    ])->assertOk()->assertJsonPath('data.authorize_url', fn (string $url): bool => str_contains($url, 'access_type=offline') && str_contains($url, 'prompt=consent'));
});

it('has a place to set the oauth app of every oauth connector in the catalogue', function (): void {
    $withoutClient = collect(require database_path('setup/connectors.php'))
        ->where('auth_type', ConnectorAuthType::OAuth2)
        ->pluck('key')
        ->reject(fn (string $key): bool => is_array(config("connectors.{$key}")) && array_key_exists('client_id', config("connectors.{$key}")) && array_key_exists('client_secret', config("connectors.{$key}")))
        ->values()
        ->all();

    expect($withoutClient)->toBe([]);
});
