<?php

declare(strict_types=1);

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Jobs\Integrations\CheckConnectedAccountJob;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\AuditLog;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('connectors.gmail', ['client_id' => 'cid', 'client_secret' => 'secret']);
    $this->workspace = Workspace::factory()->create();
    $this->owner = $this->workspace->owner;
    $this->gmail = Connector::factory()->oauth()->create(['key' => 'gmail', 'name' => 'Gmail']);
    $this->credential = fn (array $attributes = []): ConnectorCredential => ConnectorCredential::query()->create([
        'workspace_id' => $this->workspace->id,
        'connector_id' => $this->gmail->id,
        'created_by' => $this->owner->id,
        'name' => 'Inbox',
        'data' => ['access_token' => 'live-token', 'refresh_token' => 'refresh-1'],
        'expires_at' => now()->addHour(),
        ...$attributes,
    ]);
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/connector-credentials";
    Passport::actingAs($this->owner);
});

it('says which oauth apps the server has no client for', function (): void {
    Connector::factory()->create(['key' => 'notion']);
    Connector::factory()->oauth()->create(['key' => 'github']);
    config()->set('connectors.github', ['client_id' => 'client-123', 'client_secret' => 'secret-123']);
    config()->set('connectors.gmail');

    expect(collect($this->getJson('/api/v1/connectors')->assertOk()->json('data.connectors'))->pluck('is_configured', 'key')->all())
        ->toMatchArray(['notion' => true, 'github' => true, 'gmail' => false]);
});

it('refuses typed-in tokens for an app that connects through oauth', function (): void {
    $this->postJson($this->base, ['connector_id' => $this->gmail->id, 'name' => 'Should fail', 'data' => ['access_token' => 'abc']])->assertUnprocessable();

    expect(ConnectorCredential::query()->exists())->toBeFalse();
});

it("keeps another workspace's account out of reach", function (): void {
    $foreign = ConnectorCredential::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'connector_id' => $this->gmail->id, 'name' => 'Theirs', 'data' => ['access_token' => 'x']]);

    $this->getJson("{$this->base}/{$foreign->id}")->assertNotFound();
    $this->patchJson("{$this->base}/{$foreign->id}", ['name' => 'x'])->assertNotFound();
    $this->deleteJson("{$this->base}/{$foreign->id}")->assertNotFound();

    expect($foreign->fresh()?->name)->toBe('Theirs');
});

it("hides another member's personal account everywhere, but shows its creator their own", function (): void {
    $colleague = workspaceMember($this->workspace, Role::Editor);
    $theirs = ($this->credential)(['created_by' => $colleague->id, 'scope' => ConnectorCredentialScope::Personal]);
    $mine = ($this->credential)(['scope' => ConnectorCredentialScope::Personal, 'name' => 'My own']);

    expect(collect($this->getJson($this->base)->assertOk()->json('data.connector_credentials'))->pluck('id')->all())
        ->toContain($mine->id)
        ->not->toContain($theirs->id);

    $this->getJson("{$this->base}/{$mine->id}")->assertOk();
    $this->getJson("{$this->base}/{$theirs->id}")->assertNotFound();
    $this->patchJson("{$this->base}/{$theirs->id}", ['name' => 'x'])->assertNotFound();
    $this->postJson("{$this->base}/{$theirs->id}/test")->assertNotFound();
});

it('connects a personal account owned by whoever added it', function (): void {
    $connector = Connector::factory()->create();

    $this->postJson($this->base, ['connector_id' => $connector->id, 'name' => 'My key', 'data' => ['api_key' => 'sk_test_personal'], 'scope' => 'personal'])
        ->assertCreated()
        ->assertJsonPath('data.connector_credential.scope', 'personal');

    expect(ConnectorCredential::query()->sole()->created_by)->toBe($this->owner->id);
});

it('swaps the default account for an app, and audits renames and default changes', function (): void {
    $first = ($this->credential)();
    $second = ($this->credential)();

    $this->postJson("{$this->base}/{$first->id}/default")->assertOk()->assertJsonPath('data.connector_credential.is_default', true);
    $this->postJson("{$this->base}/{$second->id}/default")->assertOk()->assertJsonPath('data.connector_credential.is_default', true);
    $this->patchJson("{$this->base}/{$second->id}", ['name' => 'Renamed'])->assertOk()->assertJsonPath('data.connector_credential.name', 'Renamed');

    expect($first->fresh()?->getAttribute('is_default'))->toBeFalse()
        ->and($second->fresh()?->getAttribute('is_default'))->toBeTrue()
        ->and(AuditLog::query()->where('workspace_id', $this->workspace->id)->get()->map(fn (AuditLog $log): mixed => $log->action instanceof BackedEnum ? $log->action->value : $log->action)->all())
        ->toContain(AuditAction::ConnectorCredentialUpdated->value, AuditAction::ConnectorCredentialDefaultChanged->value);
});

it('refuses a personal account as the replacement for a shared one', function (): void {
    $old = ($this->credential)();
    $personal = ($this->credential)(['scope' => ConnectorCredentialScope::Personal]);

    $this->deleteJson("{$this->base}/{$old->id}", ['replace_with' => $personal->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'A shared account can only be replaced by another shared account.');

    expect($old->fresh())->not->toBeNull();
});

it('records whose account a check finds, keeps the result, and does not count the check as a use', function (): void {
    Http::fake(['www.googleapis.com/oauth2/v3/tokeninfo*' => Http::response(['email' => 'me@example.com'])]);
    $credential = ($this->credential)();

    $this->postJson("{$this->base}/{$credential->id}/test")
        ->assertOk()
        ->assertJsonPath('data.result.ok', true)
        ->assertJsonPath('data.result.account', 'me@example.com');

    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'access_token=live-token'));
    $credential->refresh();
    expect($credential->account_label)->toBe('me@example.com')
        ->and($credential->last_test_ok)->toBeTrue()
        ->and($credential->last_tested_at)->not->toBeNull()
        ->and($credential->last_used_at)->toBeNull();

    $this->getJson("{$this->base}/{$credential->id}")
        ->assertJsonPath('data.connector_credential.account_label', 'me@example.com')
        ->assertJsonPath('data.connector_credential.last_test_ok', true);
});

it('reports a token the app refuses as needing a reconnect', function (): void {
    Http::fake(['www.googleapis.com/oauth2/v3/tokeninfo*' => Http::response(['error' => 'invalid_token'], 400)]);

    $this->postJson("{$this->base}/".($this->credential)()->id.'/test')
        ->assertOk()
        ->assertJsonPath('data.result.ok', false)
        ->assertJsonPath('data.result.message', "Gmail rejected this account's access. Reconnect it to keep it working.");
});

it('reports an expired account that cannot be renewed without calling the app', function (): void {
    Http::fake();
    $credential = ($this->credential)(['data' => ['access_token' => 'old-token'], 'expires_at' => now()->subHour()]);

    $response = $this->postJson("{$this->base}/{$credential->id}/test")->assertOk()->assertJsonPath('data.result.ok', false);

    expect($response->json('data.result.message'))->toContain('needs to be reconnected');
    Http::assertNothingSent();
});

it('reports an app it cannot reach without failing the request', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('timed out'));

    $response = $this->postJson("{$this->base}/".($this->credential)()->id.'/test')->assertOk()->assertJsonPath('data.result.ok', false);

    expect($response->json('data.result.message'))->toContain("Couldn't reach");
});

it('limits account checks per member', function (): void {
    Http::fake(['*' => Http::response(['email' => 'me@example.com'])]);
    $credential = ($this->credential)();

    foreach (range(1, 10) as $attempt) {
        $this->postJson("{$this->base}/{$credential->id}/test")->assertOk();
    }

    $this->postJson("{$this->base}/{$credential->id}/test")->assertTooManyRequests();
});

it('lists the workflows that pin an account, leaving out deleted ones and other workspaces', function (): void {
    $credential = ($this->credential)();
    $pinned = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Pinned flow', 'slug' => 'pinned', 'created_by' => $this->owner->id]);
    $pinned->nodes()->create(['key' => 'send', 'type' => 'gmail_send_email', 'config' => ['credential_id' => $credential->id]]);
    $deleted = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Deleted flow', 'slug' => 'deleted', 'created_by' => $this->owner->id]);
    $deleted->nodes()->create(['key' => 'send', 'type' => 'gmail_send_email', 'config' => ['credential_id' => $credential->id]]);
    $deleted->delete();
    $foreign = Workflow::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Foreign flow', 'slug' => 'foreign']);
    $foreign->nodes()->create(['key' => 'send', 'type' => 'gmail_send_email', 'config' => ['credential_id' => $credential->id]]);

    expect(collect($this->getJson("{$this->base}/{$credential->id}/usage")->assertOk()->json('data.usage.workflows'))->pluck('name')->all())->toBe(['Pinned flow']);
});

it('queues checks only for working accounts not checked recently', function (): void {
    Queue::fake();
    $stale = ($this->credential)();
    ($this->credential)()->forceFill(['last_tested_at' => now()->subHour()])->save();
    ($this->credential)(['data' => ['access_token' => 'dead'], 'expires_at' => now()->subDay()]);

    $this->artisan('connectors:check')->assertSuccessful();

    Queue::assertPushed(CheckConnectedAccountJob::class, 1);
    Queue::assertPushed(CheckConnectedAccountJob::class, fn (CheckConnectedAccountJob $job): bool => $job->credentialId === $stale->id);
});
