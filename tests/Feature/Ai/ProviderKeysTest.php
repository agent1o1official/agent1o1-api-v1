<?php

declare(strict_types=1);

use App\Enums\Ai\AiCallKind;
use App\Enums\Ai\AiCallStatus;
use App\Enums\Ai\AiProviderAuthMethod;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('app.frontend_url', 'https://beta.example.test');
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Add a member with a role and sign in as them. */
function signInMember(Workspace $workspace, string $role): User
{
    $member = User::factory()->create();
    $workspace->members()->create(['user_id' => $member->id, 'role' => $role]);
    Passport::actingAs($member);

    return $member;
}

/** Store a key directly. */
function storedKey(Workspace $workspace, array $attributes = []): AiProviderCredential
{
    return AiProviderCredential::query()->create([
        'workspace_id' => $workspace->id,
        'created_by' => $workspace->owner_id,
        'execution_provider' => 'anthropic',
        'data' => ['api_key' => 'sk-ant-secret-key-1234'],
        'key_hint' => 'sk-a…1234',
        'validation_status' => AiProviderCredentialStatus::Valid,
        ...$attributes,
    ]);
}

it('adds a key the provider accepts, shows only its hint, and refuses one it rejects', function (): void {
    Http::fakeSequence('api.anthropic.com/v1/models')->push(['data' => []])->push([], 401);

    $this->postJson("{$this->base}/ai-provider-credentials", ['execution_provider' => 'anthropic', 'api_key' => 'sk-ant-secret-key-1234'])
        ->assertCreated()
        ->assertJsonPath('data.ai_provider_credential.key_hint', 'sk-a…1234')
        ->assertJsonPath('data.ai_provider_credential.is_default', true)
        ->assertJsonMissingPath('data.ai_provider_credential.data');

    $this->postJson("{$this->base}/ai-provider-credentials", ['execution_provider' => 'anthropic', 'api_key' => 'sk-ant-wrong-key-9999'])
        ->assertJsonValidationErrors('api_key');

    expect(AiProviderCredential::query()->count())->toBe(1)
        ->and(AiProviderCredential::query()->sole()->apiKey())->toBe('sk-ant-secret-key-1234');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-api-key', 'sk-ant-secret-key-1234'));
});

it('refuses personal keys when the policy turns them off, and hides them from others', function (): void {
    WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'allow_personal_keys' => false]);
    signInMember($this->workspace, 'member');

    $this->postJson("{$this->base}/ai-provider-credentials", ['execution_provider' => 'anthropic', 'api_key' => 'sk-ant-secret-key-1234', 'scope' => 'personal'])
        ->assertJsonValidationErrors('scope');

    $personal = storedKey($this->workspace, ['scope' => ConnectorCredentialScope::Personal]);

    $this->getJson("{$this->base}/ai-provider-credentials")->assertJsonCount(0, 'data.ai_provider_credentials');
    $this->deleteJson("{$this->base}/ai-provider-credentials/{$personal->id}")->assertNotFound();
});

it('promotes the next key when the default is removed, and restores it without stealing the default', function (): void {
    $first = storedKey($this->workspace);
    $first->markAsDefault();
    $second = storedKey($this->workspace);

    $this->deleteJson("{$this->base}/ai-provider-credentials/{$first->id}")->assertNoContent();
    expect($second->refresh()->is_default)->toBeTrue();

    $this->postJson("{$this->base}/ai-provider-credentials/{$first->id}/restore")->assertOk()->assertJsonPath('data.ai_provider_credential.is_default', false);
});

it('alerts owners once when a key stops working', function (): void {
    $key = storedKey($this->workspace);
    Http::fake(['api.anthropic.com/v1/models' => Http::response([], 401)]);

    $this->postJson("{$this->base}/ai-provider-credentials/{$key->id}/validate")->assertJsonPath('data.result.ok', false);
    $this->postJson("{$this->base}/ai-provider-credentials/{$key->id}/validate");

    expect($key->refresh()->validation_status)->toBe(AiProviderCredentialStatus::Invalid)
        ->and(InboxNotification::query()->count())->toBe(1);
});

it('connects openrouter in one click, once, only for the person who started it', function (): void {
    Http::fake([
        'openrouter.ai/api/v1/auth/keys' => Http::response(['key' => 'sk-or-connected-key-55']),
        'openrouter.ai/api/v1/key' => Http::response(['data' => []]),
    ]);

    $started = $this->postJson("{$this->base}/ai-providers/openrouter/connect")->assertOk()->assertJsonPath('data.scope', 'team');
    parse_str((string) parse_url((string) $started->json('data.authorize_url'), PHP_URL_QUERY), $query);
    expect($query['callback_url'])->toBe('https://beta.example.test/oauth/ai-provider-complete');

    Passport::actingAs(User::factory()->create());
    $this->postJson('/api/v1/ai-providers/connect/complete', ['state' => $query['state'], 'code' => 'c1'])->assertUnprocessable();

    Passport::actingAs($this->workspace->owner);
    $started = $this->postJson("{$this->base}/ai-providers/openrouter/connect");
    parse_str((string) parse_url((string) $started->json('data.authorize_url'), PHP_URL_QUERY), $query);

    $this->postJson('/api/v1/ai-providers/connect/complete', ['state' => $query['state'], 'code' => 'c1'])->assertOk()
        ->assertJsonPath('data.ai_provider_credential.execution_provider', 'openrouter')
        ->assertJsonPath('data.ai_provider_credential.workspace_id', $this->workspace->id);
    $this->postJson('/api/v1/ai-providers/connect/complete', ['state' => $query['state'], 'code' => 'c1'])->assertUnprocessable();

    expect(AiProviderCredential::query()->sole()->apiKey())->toBe('sk-or-connected-key-55');
});

it('marks a connection it cannot renew as needing a reconnect, and alerts', function (): void {
    config()->set('byok.providers.huggingface.connect.client_id', 'hf_client');
    $key = storedKey($this->workspace, ['execution_provider' => 'huggingface', 'auth_method' => AiProviderAuthMethod::OAuth, 'data' => ['api_key' => 'at', 'refresh_token' => 'rt'], 'token_expires_at' => now()->addMinute()]);
    Http::fake(['huggingface.co/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $this->artisan('ai-credentials:refresh-tokens')->assertSuccessful();

    expect($key->refresh()->validation_status)->toBe(AiProviderCredentialStatus::Invalid)
        ->and(InboxNotification::query()->count())->toBe(1);
});

it('previews which models a stricter policy would stop', function (): void {
    config()->set('ai.providers.anthropic.key', 'sk-platform');
    $model = ModelCatalog::query()->create(['slug' => 'm', 'display_name' => 'Model M', 'brand' => 'acme']);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'm-1']);

    $this->postJson("{$this->base}/ai-key-policy/preview", ['platform_usage' => 'never'])
        ->assertOk()
        ->assertJsonPath('data.impact.unavailable_models.0.display_name', 'Model M');

    $this->putJson("{$this->base}/ai-key-policy", ['platform_usage' => 'never'])->assertOk()->assertJsonPath('data.policy.platform_usage', 'never');
});

it('shows what a key was used for in the last 30 days, and why it last failed', function (): void {
    ModelCatalog::query()->create(['slug' => 'm', 'display_name' => 'Model M', 'brand' => 'acme'])->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'm-1']);
    $key = storedKey($this->workspace);
    $call = fn (array $attributes = []): AiCallEvent => AiCallEvent::query()->create([
        'occurred_at' => now()->subDay(), 'workspace_id' => $this->workspace->id, 'feature' => 'workflow', 'kind' => AiCallKind::Text, 'provider' => 'anthropic', 'model' => 'm-1',
        'own_key' => true, 'ai_provider_credential_id' => $key->id, 'status' => AiCallStatus::Ok, 'input_tokens' => 100, 'output_tokens' => 20, 'price_status' => 'own_key', ...$attributes,
    ]);
    $call();
    $call(['status' => AiCallStatus::FailedOver, 'input_tokens' => 0, 'output_tokens' => 0, 'error_message' => 'Rate limited.']);
    $call(['model' => 'm-unlisted']);
    $call(['occurred_at' => now()->subDays(31)]);
    $call(['ai_provider_credential_id' => storedKey($this->workspace)->id]);

    $this->getJson("{$this->base}/ai-provider-credentials/{$key->id}/usage")
        ->assertOk()
        ->assertJsonPath('data.usage.calls', 3)
        ->assertJsonPath('data.usage.failed_calls', 1)
        ->assertJsonPath('data.usage.input_tokens', 200)
        ->assertJsonPath('data.usage.models.0', ['model' => 'm-1', 'display_name' => 'Model M', 'calls' => 2, 'failed_calls' => 1, 'input_tokens' => 100, 'output_tokens' => 20])
        ->assertJsonPath('data.usage.models.1.display_name', 'm-unlisted')
        ->assertJsonPath('data.usage.last_failure.message', 'Rate limited.');
});

it('says what removing a key does: another key takes over, the platform does, or its models stop', function (): void {
    config()->set('ai.providers.anthropic.key', 'sk-platform');
    ModelCatalog::query()->create(['slug' => 'm', 'display_name' => 'Model M', 'brand' => 'acme'])->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'm-1']);
    $key = storedKey($this->workspace, ['is_default' => true]);
    $url = "{$this->base}/ai-provider-credentials/{$key->id}/usage";

    $this->getJson($url)->assertOk()
        ->assertJsonPath('data.removal.replacement', null)
        ->assertJsonPath('data.removal.models_on_platform.*.display_name', ['Model M'])
        ->assertJsonPath('data.removal.unavailable_models', []);

    WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'platform_usage' => 'never']);

    $this->getJson($url)
        ->assertJsonPath('data.removal.unavailable_models.*.display_name', ['Model M'])
        ->assertJsonPath('data.removal.models_on_platform', []);

    storedKey($this->workspace, ['scope' => ConnectorCredentialScope::Personal]);
    storedKey($this->workspace, ['validation_status' => AiProviderCredentialStatus::Invalid]);

    $this->getJson($url)->assertJsonPath('data.removal.replacement', null);

    $spare = storedKey($this->workspace, ['name' => 'Spare']);

    $this->getJson($url)
        ->assertJsonPath('data.removal.replacement.id', $spare->id)
        ->assertJsonPath('data.removal.unavailable_models', []);
});

it('counts a model set to run only on the key as stopping when it is removed', function (): void {
    config()->set('ai.providers.anthropic.key', 'sk-platform');
    $model = ModelCatalog::query()->create(['slug' => 'm', 'display_name' => 'Model M', 'brand' => 'acme']);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'm-1']);
    WorkspaceModelPreference::query()->create(['workspace_id' => $this->workspace->id, 'model_catalog_id' => $model->id, 'own_key_provider' => 'anthropic', 'strict' => true]);

    $this->getJson("{$this->base}/ai-provider-credentials/".storedKey($this->workspace)->id.'/usage')
        ->assertJsonPath('data.removal.unavailable_models.*.display_name', ['Model M'])
        ->assertJsonPath('data.removal.models_on_platform', []);
});

it("keeps the usage of someone else's personal key out of sight", function (): void {
    $key = storedKey($this->workspace, ['scope' => ConnectorCredentialScope::Personal]);
    signInMember($this->workspace, 'admin');

    $this->getJson("{$this->base}/ai-provider-credentials/{$key->id}/usage")->assertNotFound();
});
