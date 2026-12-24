<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\OAuthConnectorState;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('app.frontend_url', 'https://beta.example.test');
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $this->workspace = Workspace::factory()->create();
    $this->connector = Connector::factory()->oauth()->create(['key' => 'acme', 'name' => 'Acme']);
    $this->initiate = "/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate";
    $this->start = fn (array $payload = []): string => (string) $this->postJson($this->initiate, [
        'connector_id' => $this->connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps', ...$payload,
    ])->assertOk()->json('data.state');
    Passport::actingAs($this->workspace->owner);
});

it('keeps only a hash of the state it hands out', function (): void {
    $response = $this->postJson($this->initiate, ['connector_id' => $this->connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps'])->assertOk();

    expect($response->json('data.authorize_url'))->toStartWith('https://provider.example.com/authorize?')
        ->and(OAuthConnectorState::query()->where('state_hash', hash('sha256', (string) $response->json('data.state')))->exists())->toBeTrue();
});

it('sends the code as a form, saves the tokens, and never shows them', function (): void {
    Http::fake(['provider.example.com/token' => Http::response(['access_token' => 'at_1', 'refresh_token' => 'rt_1', 'token_type' => 'bearer', 'expires_in' => 3600])]);

    $response = $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => ($this->start)(), 'code' => 'code_1'])
        ->assertOk()
        ->assertJsonPath('message', 'App connected.')
        ->assertJsonPath('data.connector_credential.workspace_id', $this->workspace->id)
        ->assertJsonMissingPath('data.connector_credential.data');

    Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Accept', 'application/json')
        && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
        && $request['code'] === 'code_1');

    $credential = ConnectorCredential::query()->sole();
    expect($response->json('data.connector_credential.id'))->toBe($credential->id)
        ->and($credential->workspace_id)->toBe($this->workspace->id)
        ->and($credential->name)->toBe('Acme')
        ->and($credential->expires_at)->not->toBeNull()
        ->and(OAuthConnectorState::query()->exists())->toBeFalse();
});

it('refuses an unknown state', function (): void {
    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => 'does-not-exist', 'code' => 'code_1'])->assertUnprocessable();
});

it('saves nothing when the app answers without a usable token', function (mixed $body): void {
    Http::fake(['provider.example.com/token' => Http::response($body)]);

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => ($this->start)(), 'code' => 'code_1'])->assertUnprocessable();

    expect(ConnectorCredential::query()->exists())->toBeFalse();
})->with([
    'provider error' => [['error' => 'bad_verification_code']],
    'missing token' => [['token_type' => 'bearer']],
    'empty token' => [['access_token' => '']],
    'whitespace token' => [['access_token' => '  ']],
    'non-string token' => [['access_token' => 123]],
    'non-json response' => ['access_token=example'],
]);

it('refuses to start for an app the server has no client for', function (): void {
    config()->set('connectors.acme');

    $this->postJson($this->initiate, ['connector_id' => $this->connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps'])
        ->assertUnprocessable()
        ->assertJsonPath('message', "Acme can't be connected on this server yet.");

    expect(OAuthConnectorState::query()->exists())->toBeFalse();
});

it('fails cleanly when the app lost its client before the code came back', function (): void {
    $state = ($this->start)();
    config()->set('connectors.acme');

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertUnprocessable();

    expect(ConnectorCredential::query()->exists())->toBeFalse();
});

it("keeps the app's error out of the answer and refuses the state a second time", function (): void {
    Http::fake(['provider.example.com/token' => Http::response(['error_description' => 'client secret secret_1 rejected'], 400)]);
    $payload = ['state' => ($this->start)(), 'code' => 'code_1'];

    $first = $this->postJson('/api/v1/connector-credentials/oauth/complete', $payload)->assertUnprocessable();
    $this->postJson('/api/v1/connector-credentials/oauth/complete', $payload)->assertUnprocessable();

    expect($first->getContent())->not->toContain('secret_1');
    Http::assertSentCount(1);
});

it('reconnects an account in place instead of adding a second one', function (): void {
    $credential = ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id, 'connector_id' => $this->connector->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Work Acme',
        'data' => ['access_token' => 'dead', 'refresh_token' => 'dead_refresh', 'refresh_rejected_at' => now()->toIso8601String()],
        'expires_at' => now()->subDay(),
    ]);
    $state = ($this->start)(['name' => 'Ignored for a reconnect', 'connector_credential_id' => $credential->id]);
    Http::fake(['provider.example.com/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'fresh_refresh', 'expires_in' => 3600])]);

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])
        ->assertOk()
        ->assertJsonPath('data.connector_credential.id', $credential->id);

    $credential->refresh();
    expect(ConnectorCredential::query()->count())->toBe(1)
        ->and($credential->name)->toBe('Work Acme')
        ->and($credential->data)->toBe(['access_token' => 'fresh', 'refresh_token' => 'fresh_refresh'])
        ->and($credential->isExpired())->toBeFalse();
});

it('does not find an account to reconnect from another workspace or another app', function (): void {
    $foreign = ConnectorCredential::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'connector_id' => $this->connector->id, 'name' => 'Theirs', 'data' => ['access_token' => 'x']]);
    $otherApp = ConnectorCredential::query()->create(['workspace_id' => $this->workspace->id, 'connector_id' => Connector::factory()->oauth()->create()->id, 'created_by' => $this->workspace->owner_id, 'name' => 'Other app', 'data' => ['access_token' => 'x']]);

    foreach ([$foreign, $otherApp] as $credential) {
        $this->postJson($this->initiate, [
            'connector_id' => $this->connector->id, 'name' => 'Nope', 'redirect_uri' => 'https://beta.example.test/oauth/apps', 'connector_credential_id' => $credential->id,
        ])->assertNotFound();
    }

    expect(OAuthConnectorState::query()->exists())->toBeFalse();
});

it('refuses to finish a connection someone else started, and burns its state', function (): void {
    Http::fake();
    $state = ($this->start)();
    Passport::actingAs(User::factory()->create());

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'victim_code'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This connection was started from a different account. Sign in as that account, or start again.');

    Http::assertNothingSent();
    expect(ConnectorCredential::query()->exists())->toBeFalse()
        ->and(OAuthConnectorState::query()->exists())->toBeFalse();
});

it('needs a signed-in member to finish', function (): void {
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => 'any', 'code' => 'any'])->assertUnauthorized();
});

it('refuses to finish once the member may no longer connect apps', function (): void {
    Http::fake();
    $member = workspaceMember($this->workspace, Role::Admin);
    Passport::actingAs($member);
    $state = ($this->start)();
    $this->workspace->members()->where('user_id', $member->id)->update(['role' => Role::Viewer]);
    Workspace::forgetRoleOf($this->workspace->id, $member->id);

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertUnprocessable();

    Http::assertNothingSent();
    expect(ConnectorCredential::query()->exists())->toBeFalse();
});

it("connects GitHub through the connector's own OAuth app, never the sign-in one", function (): void {
    $github = Connector::factory()->oauth()->create(['key' => 'github']);
    config()->set('services.github', ['client_id' => 'sign-in-client', 'client_secret' => 'sign-in-secret']);
    config()->set('connectors.github', ['client_id' => null, 'client_secret' => null]);

    expect($github->isConfigured())->toBeFalse();

    config()->set('connectors.github', ['client_id' => 'connector-client', 'client_secret' => 'connector-secret']);

    expect($this->postJson($this->initiate, ['connector_id' => $github->id, 'name' => 'GitHub', 'redirect_uri' => 'https://beta.example.test/oauth/apps'])->assertOk()->json('data.authorize_url'))
        ->toContain('client_id=connector-client')
        ->not->toContain('sign-in-client');
});

it('learns whose account it is right after connecting', function (): void {
    config()->set('connectors.gmail', ['client_id' => 'cid', 'client_secret' => 'secret']);
    $this->connector = Connector::factory()->oauth()->create(['key' => 'gmail', 'name' => 'Gmail']);
    Http::fake([
        'provider.example.com/token' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'r', 'expires_in' => 3600]),
        'www.googleapis.com/oauth2/v3/tokeninfo*' => Http::response(['email' => 'new@example.com']),
    ]);

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => ($this->start)(), 'code' => 'code_1'])
        ->assertOk()
        ->assertJsonPath('data.connector_credential.account_label', 'new@example.com')
        ->assertJsonPath('data.connector_credential.last_test_ok', true);
});

it('keeps the connection when checking the account fails', function (): void {
    Exceptions::fake();
    config()->set('connectors.gmail', ['client_id' => 'cid', 'client_secret' => 'secret']);
    $this->connector = Connector::factory()->oauth()->create(['key' => 'gmail', 'name' => 'Gmail']);
    Http::fake([
        'provider.example.com/token' => Http::response(['access_token' => 'fresh', 'expires_in' => 3600]),
        'www.googleapis.com/oauth2/v3/tokeninfo*' => fn (): never => throw new RuntimeException('Google broke'),
    ]);

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => ($this->start)(), 'code' => 'code_1'])
        ->assertOk()
        ->assertJsonPath('data.connector_credential.account_label', null);

    Exceptions::assertReported(RuntimeException::class);
    expect(ConnectorCredential::query()->count())->toBe(1);
});
