<?php

declare(strict_types=1);

use App\Actions\Integrations\RefreshConnectedAccount;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Jobs\Integrations\RefreshConnectedAccountJob;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Integrations\Secret;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\CredentialResolver;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Secrets\SecretRedactor;
use App\Services\Integrations\Secrets\SecretResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('app.frontend_url', 'https://beta.example.test');
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/** Save an account for a connector in the workspace. */
function account(Workspace $workspace, Connector $connector, array $attributes = []): ConnectorCredential
{
    return ConnectorCredential::query()->create([
        'workspace_id' => $workspace->id,
        'connector_id' => $connector->id,
        'created_by' => $workspace->owner_id,
        'name' => 'Main',
        'data' => ['api_key' => 'key_123'],
        ...$attributes,
    ]);
}

it('lists the app catalogue', function (): void {
    syncSetup('connectors');

    $this->getJson('/api/v1/connectors')
        ->assertOk()
        ->assertJsonCount(Connector::query()->where('is_active', true)->count(), 'data.connectors')
        ->assertJsonPath('data.connectors.0.is_featured', true);
});

it('connects an account with a key, and never shows the key', function (): void {
    $connector = Connector::factory()->create();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials", ['connector_id' => $connector->id, 'name' => 'Main', 'data' => []])
        ->assertUnprocessable()
        ->assertJsonPath('message', "{$connector->name} needs: API key.");

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials", ['connector_id' => $connector->id, 'name' => 'Main', 'data' => ['api_key' => 'key_123']])
        ->assertCreated()
        ->assertJsonMissingPath('data.connector_credential.data');

    expect(ConnectorCredential::query()->sole()->data)->toBe(['api_key' => 'key_123']);
});

it('lets a typed-in account say when it runs out, and change or clear that later', function (): void {
    $connector = Connector::factory()->create();

    $id = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials", ['connector_id' => $connector->id, 'name' => 'Main', 'data' => ['api_key' => 'key_123'], 'expires_at' => '2027-03-01T00:00:00Z'])
        ->assertCreated()
        ->json('data.connector_credential.id');

    expect(ConnectorCredential::query()->findOrFail($id)->expires_at?->toDateString())->toBe('2027-03-01');

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$id}", ['name' => 'Renamed'])->assertOk();
    expect(ConnectorCredential::query()->findOrFail($id)->expires_at?->toDateString())->toBe('2027-03-01');

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$id}", ['expires_at' => null])->assertOk();
    expect(ConnectorCredential::query()->findOrFail($id)->expires_at)->toBeNull();
});

it("keeps someone's personal account out of everyone else's sight", function (): void {
    $connector = Connector::factory()->create();
    $member = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $member->id, 'role' => 'admin']);
    $personal = account($this->workspace, $connector, ['scope' => ConnectorCredentialScope::Personal]);
    Passport::actingAs($member);

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials")->assertJsonCount(0, 'data.connector_credentials');
    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$personal->id}")->assertNotFound();

    $elsewhere = account(Workspace::factory()->create(), $connector);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$elsewhere->id}")->assertNotFound();
});

it('connects through oauth once, only for the person who started it', function (): void {
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $connector = Connector::factory()->oauth()->create(['key' => 'acme']);
    Http::fake(['provider.example.com/token' => Http::response(['access_token' => 'at_1', 'refresh_token' => 'rt_1', 'expires_in' => 3600])]);

    $started = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate", [
        'connector_id' => $connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps',
    ])->assertOk();

    expect($started->json('data.authorize_url'))->toContain('client_id=client_1')->toContain('scope=read+write');
    $state = (string) $started->json('data.state');

    Passport::actingAs(User::factory()->create());
    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertUnprocessable();

    Passport::actingAs($this->workspace->owner);
    $state = (string) $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate", [
        'connector_id' => $connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps',
    ])->json('data.state');

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertOk();
    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertUnprocessable();

    expect(ConnectorCredential::query()->sole()->data)->toMatchArray(['access_token' => 'at_1', 'refresh_token' => 'rt_1']);
});

it('keeps a refresh token on reconnect unless the app already refused it', function (bool $refused, ?string $expected): void {
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $connector = Connector::factory()->oauth()->create(['key' => 'acme']);
    $credential = account($this->workspace, $connector, ['data' => ['access_token' => 'old', 'refresh_token' => 'rt_old', ...($refused ? ['refresh_rejected_at' => now()->toIso8601String()] : [])]]);
    Http::fake(['provider.example.com/token' => Http::response(['access_token' => 'at_new', 'expires_in' => 3600])]);

    $state = (string) $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate", [
        'connector_id' => $connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://beta.example.test/oauth/apps', 'connector_credential_id' => $credential->id,
    ])->json('data.state');

    $this->postJson('/api/v1/connector-credentials/oauth/complete', ['state' => $state, 'code' => 'code_1'])->assertOk();

    expect($credential->fresh()?->data['refresh_token'] ?? null)->toBe($expected)
        ->and($credential->fresh()?->data)->not->toHaveKey('refresh_rejected_at');
})->with([
    'still good' => [false, 'rt_old'],
    'refused' => [true, null],
]);

it('moves what uses an account onto another before disconnecting it', function (): void {
    $connector = Connector::factory()->create();
    $old = account($this->workspace, $connector, ['name' => 'Old', 'is_default' => true]);
    $new = account($this->workspace, $connector, ['name' => 'New']);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Sync', 'slug' => 'sync', 'created_by' => $this->workspace->owner_id]);
    $step = $workflow->nodes()->create(['key' => 'send', 'type' => 'acme.send', 'config' => ['credential_id' => $old->id, 'to' => 'x']]);
    $version = $workflow->versions()->create(['version' => 1, 'graph' => ['nodes' => [['key' => 'send', 'type' => 'acme.send', 'config' => ['credential_id' => $old->id]]], 'edges' => []]]);
    $workflow->forceFill(['current_version_id' => $version->id])->save();

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$old->id}", ['replace_with' => account($this->workspace, Connector::factory()->create())->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The replacement must be another account for the same app.');

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$old->id}", ['replace_with' => $new->id])->assertNoContent();

    expect(ConnectorCredential::query()->find($old->id))->toBeNull()
        ->and($step->fresh()?->config)->toBe(['credential_id' => $new->id, 'to' => 'x'])
        ->and($version->fresh()?->graph['nodes'][0]['config']['credential_id'] ?? null)->toBe($new->id)
        ->and($new->fresh()?->getAttribute('is_default'))->toBeTrue();
});

it('moves the live polling triggers that use an account when it is replaced', function (): void {
    $connector = Connector::factory()->create();
    $old = account($this->workspace, $connector, ['name' => 'Old']);
    $new = account($this->workspace, $connector, ['name' => 'New']);
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Poll', 'slug' => 'poll', 'created_by' => $this->workspace->owner_id]);
    $trigger = Trigger::query()->create(['workspace_id' => $this->workspace->id, 'target_type' => 'workflow', 'target_id' => $workflow->id, 'type' => TriggerType::Polling, 'config' => ['url' => 'https://api.example.com/items'], 'credential_id' => $old->id, 'created_by' => $this->workspace->owner_id, 'is_active' => true]);

    $this->deleteJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/{$old->id}", ['replace_with' => $new->id])->assertNoContent();

    expect($trigger->fresh()?->credential_id)->toBe($new->id);
});

it('only sends oauth codes back to our own frontend', function (): void {
    $connector = Connector::factory()->oauth()->create();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/connector-credentials/oauth/initiate", [
        'connector_id' => $connector->id, 'name' => 'Acme', 'redirect_uri' => 'https://evil.example.com/steal',
    ])->assertJsonValidationErrors('redirect_uri');
});

it('renews an access token about to run out, and asks for a reconnect when the app refuses', function (): void {
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $credential = account($this->workspace, Connector::factory()->oauth()->create(['key' => 'acme']), [
        'data' => ['access_token' => 'old', 'refresh_token' => 'rt_1'],
        'expires_at' => now()->addSeconds(30),
    ]);
    Http::fakeSequence('provider.example.com/token')->push(['access_token' => 'new', 'expires_in' => 3600])->push(['error' => 'invalid_grant'], 400);

    expect(resolve(CredentialTokens::class)->accessToken($credential))->toBe('new');

    $credential->refresh()->update(['expires_at' => now()->subMinute()]);

    expect(fn () => resolve(CredentialTokens::class)->accessToken($credential))->toThrow(ConnectorFailed::class, 'needs to be reconnected');
    expect($credential->fresh()?->data)->toHaveKey('refresh_rejected_at');
});

it('does not ask for a reconnect when the provider is down, and lets the background renewal try again', function (): void {
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $credential = account($this->workspace, Connector::factory()->oauth()->create(['key' => 'acme']), [
        'data' => ['access_token' => 'old', 'refresh_token' => 'rt_1'],
        'expires_at' => now()->addMinutes(5),
    ]);
    Http::fake(['provider.example.com/token' => Http::response('Service Unavailable', 503)]);

    expect(fn () => new RefreshConnectedAccountJob($credential->id)->handle(resolve(RefreshConnectedAccount::class)))->toThrow(RequestException::class);
    expect($credential->fresh()?->data)->not->toHaveKey('refresh_rejected_at');
});

it('renews tokens that run out in the next few minutes ahead of time, but not ones with time left', function (): void {
    config()->set('connectors.acme', ['client_id' => 'client_1', 'client_secret' => 'secret_1']);
    $connector = Connector::factory()->oauth()->create(['key' => 'acme']);
    $soon = account($this->workspace, $connector, ['name' => 'Soon', 'data' => ['access_token' => 'old', 'refresh_token' => 'rt_1'], 'expires_at' => now()->addMinutes(5)]);
    $later = account($this->workspace, $connector, ['name' => 'Later', 'data' => ['access_token' => 'old', 'refresh_token' => 'rt_2'], 'expires_at' => now()->addHour()]);
    Http::fake(['provider.example.com/token' => Http::response(['access_token' => 'new', 'expires_in' => 3600])]);

    $this->artisan('connectors:refresh-expiring')->expectsOutputToContain('Queued 1 token refreshes')->assertSuccessful();

    expect($soon->fresh()?->data['access_token'])->toBe('new')
        ->and($later->fresh()?->data['access_token'])->toBe('old');
});

it('uses the account a step names, else the default', function (): void {
    $connector = Connector::factory()->create(['key' => 'acme']);
    $first = account($this->workspace, $connector, ['name' => 'First']);
    $second = account($this->workspace, $connector, ['name' => 'Second']);
    $resolver = resolve(CredentialResolver::class);

    expect(fn () => $resolver->resolve('acme', $this->workspace->id, null))->toThrow(ConnectorFailed::class);

    $second->markAsDefault();

    expect($resolver->resolve('acme', $this->workspace->id, null)->id)->toBe($second->id)
        ->and($resolver->resolve('acme', $this->workspace->id, null, $first->id)->id)->toBe($first->id);
});

it('keeps secrets hidden and variables readable', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/secrets", ['key' => 'STRIPE_KEY', 'value' => 'sk_live_1'])
        ->assertCreated()
        ->assertJsonPath('data.secret.value', null);
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/secrets", ['key' => 'REGION', 'value' => 'eu', 'is_secret' => false])
        ->assertJsonPath('data.secret.value', 'eu');
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/secrets", ['key' => 'STRIPE_KEY', 'value' => 'again'])->assertJsonValidationErrors('key');
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/secrets", ['key' => 'lower_case', 'value' => 'x'])->assertJsonValidationErrors(['key' => 'uppercase letters, digits and underscores']);

    $elsewhere = Secret::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'key' => 'OTHER', 'value' => 'x']);
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/secrets/{$elsewhere->id}")->assertNotFound();

    expect($this->workspace->auditLogs()->pluck('metadata')->toJson())->not->toContain('sk_live_1');
});

it('refuses to reveal a secret by turning it into a variable without a new value', function (): void {
    $secret = Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_1']);

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/secrets/{$secret->id}", ['is_secret' => false])
        ->assertJsonValidationErrors('value');

    expect($secret->fresh()?->is_secret)->toBeTrue();

    $this->patchJson("/api/v1/workspaces/{$this->workspace->id}/secrets/{$secret->id}", ['is_secret' => false, 'value' => 'eu-west'])
        ->assertOk()
        ->assertJsonPath('data.secret.value', 'eu-west');
});

it('scrubs a secret that comes back JSON-escaped', function (): void {
    $value = "line one\n\"two\"/three";

    expect(resolve(SecretRedactor::class)->redactString((string) json_encode(['echo' => $value]), [$value]))->toBe('{"echo":"[redacted]"}');
});

it('marks a secret used without making it look changed', function (): void {
    $secret = Secret::query()->create(['workspace_id' => $this->workspace->id, 'key' => 'API_TOKEN', 'value' => 'tok_live_1']);
    $changedAt = $secret->updated_at;
    $this->travel(1)->hours();

    resolve(SecretResolver::class)->forConfig($this->workspace->id, ['text' => '{{ secrets.API_TOKEN }}']);

    expect($secret->fresh()?->last_used_at)->not->toBeNull()
        ->and($secret->fresh()?->updated_at?->equalTo($changedAt))->toBeTrue();
});
