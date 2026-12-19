<?php

declare(strict_types=1);

use App\Ai\Agents\Admin\RouteProbeAgent;
use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Agents\Agent;
use App\Models\Ai\AiEndpoint;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelPriceVersion;
use App\Models\Ai\ModelRoute;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Http\RetriesProviderConnections;
use App\Services\Ai\Routing\EndpointRateLimiter;
use App\Services\Ai\Routing\ProviderPauses;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const MODELS_API = '/api/super-admin/v1/models';

beforeEach(function (): void {
    config(['ai.providers.openai.key' => 'platform-key', 'ai.providers.anthropic.key' => 'platform-key']);
    $this->admin = superAdmin();
    $this->headers = superAdminHeaders($this->admin);
    $this->model = ModelCatalog::query()->create(['slug' => 'gpt-a', 'display_name' => 'GPT A', 'brand' => 'openai', 'is_active' => false]);
});

it('adds routes to a model, reorders them and tests one with a real call', function (): void {
    RouteProbeAgent::fake(['OK']);

    $first = $this->postJson(MODELS_API."/{$this->model->id}/routes", stepUp($this->admin, ['execution_provider' => 'openai', 'execution_model_id' => 'gpt-a']), $this->headers)->assertCreated()->json('data.id');
    $second = $this->postJson(MODELS_API."/{$this->model->id}/routes", stepUp($this->admin, ['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x']), $this->headers)->assertCreated()->json('data.id');

    $this->postJson(MODELS_API."/{$this->model->id}/routes/reorder", stepUp($this->admin, ['route_ids' => [$second, $first]]), $this->headers)->assertOk();
    expect(ModelRoute::query()->find($second)?->getAttribute('priority'))->toBeLessThan(ModelRoute::query()->find($first)?->getAttribute('priority'));

    $this->postJson(MODELS_API."/{$this->model->id}/routes/{$first}/test", ['reason' => 'Checking the route answers'], $this->headers)->assertOk()->assertJsonPath('data.ok', true);
    expect(SuperAdminAuditLog::query()->where('action', 'like', 'models.route.%')->count())->toBeGreaterThanOrEqual(3);
});

it('retires a model to a replacement and moves the agents on it', function (): void {
    $replacement = ModelCatalog::query()->create(['slug' => 'gpt-b', 'display_name' => 'GPT B', 'brand' => 'openai', 'is_active' => true]);
    $workspace = Workspace::factory()->create();
    $agent = Agent::query()->create(['workspace_id' => $workspace->id, 'name' => 'Helper', 'slug' => 'helper', 'instructions' => 'Help.', 'model_catalog_id' => $this->model->id]);

    $this->getJson(MODELS_API."/{$this->model->id}/retirement-impact", $this->headers)->assertOk()->assertJsonPath('data.agents', 1);
    $this->postJson(MODELS_API."/{$this->model->id}/retire", stepUp($this->admin, ['replacement_slug' => 'gpt-b']), $this->headers)->assertOk();

    expect($agent->refresh()->getAttribute('model_catalog_id'))->toBe($replacement->id);
});

it('retires a model on its date, moving Orb settings to the replacement with an audit entry', function (): void {
    $replacement = ModelCatalog::query()->create(['slug' => 'gpt-b', 'display_name' => 'GPT B', 'brand' => 'openai', 'is_active' => true]);
    $this->model->forceFill(['is_active' => true, 'retires_at' => now()->addDay(), 'replacement_slug' => 'gpt-b'])->save();
    $workspace = Workspace::factory()->create();
    $settings = OrbSettings::query()->create(['workspace_id' => $workspace->id, 'user_id' => $workspace->owner_id, 'model_catalog_id' => $this->model->id]);

    $this->artisan('models:retire-due')->assertSuccessful();
    expect($this->model->refresh()->is_active)->toBeTrue();

    $this->travel(2)->days();
    $this->artisan('models:retire-due')->assertSuccessful();

    expect($this->model->refresh()->is_active)->toBeFalse()
        ->and($settings->refresh()->model_catalog_id)->toBe($replacement->id)
        ->and(SuperAdminAuditLog::query()->where('action', 'models.retired')->sole()->getAttribute('after'))->toMatchArray(['orb_settings' => 1]);
});

it('retires models whose date has come on schedule', function (): void {
    $replacement = ModelCatalog::query()->create(['slug' => 'gpt-b', 'display_name' => 'GPT B', 'brand' => 'openai', 'is_active' => true]);
    $due = ModelCatalog::query()->create(['slug' => 'gpt-due', 'display_name' => 'GPT Due', 'brand' => 'openai', 'is_active' => true, 'retires_at' => now()->subMinute(), 'replacement_slug' => 'gpt-b']);
    $later = ModelCatalog::query()->create(['slug' => 'gpt-later', 'display_name' => 'GPT Later', 'brand' => 'openai', 'is_active' => true, 'retires_at' => now()->addDay(), 'replacement_slug' => 'gpt-b']);
    $agent = Agent::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Helper', 'slug' => 'helper', 'instructions' => 'Help.', 'model_catalog_id' => $due->id]);

    $this->artisan('models:retire-due')->assertSuccessful();

    expect($due->refresh()->is_active)->toBeFalse()
        ->and($later->refresh()->is_active)->toBeTrue()
        ->and($agent->refresh()->getAttribute('model_catalog_id'))->toBe($replacement->id)
        ->and(SuperAdminAuditLog::query()->where('action', 'models.retired')->count())->toBe(1);
});

it('sets a price as a new version and verifies it', function (): void {
    $price = ['reason' => 'Matching the provider list', 'provider' => 'openai', 'model_id' => 'gpt-a', 'input_per_mtok' => 3, 'output_per_mtok' => 15, 'source' => 'provider_list'];

    $id = $this->putJson(MODELS_API.'/prices', $price, $this->headers)->assertOk()->json('data.id');
    $this->putJson(MODELS_API.'/prices', [...$price, 'output_per_mtok' => 12], $this->headers)->assertOk();

    expect(ModelPriceVersion::query()->count())->toBe(2)->and(ModelPriceVersion::query()->whereNull('effective_to')->value('version'))->toBe(2);
    $this->getJson(MODELS_API."/prices/{$id}/versions", $this->headers)->assertOk();
    $this->getJson(MODELS_API.'/prices/readiness', $this->headers)->assertOk();
});

it('refuses an endpoint on a private address and accepts a public one', function (): void {
    $this->postJson(MODELS_API.'/endpoints', stepUp($this->admin, ['slug' => 'local', 'name' => 'Local', 'base_url' => 'https://10.0.0.5/v1']), $this->headers)->assertUnprocessable();
    $this->postJson(MODELS_API.'/endpoints', stepUp($this->admin, ['slug' => 'box', 'name' => 'Box', 'base_url' => 'https://8.8.8.8/v1', 'api_key' => 'sk-123456']), $this->headers)
        ->assertCreated()->assertJsonMissingPath('data.api_key');
});

it('pauses and resumes a provider', function (): void {
    $this->postJson(MODELS_API.'/providers/openai/pause', stepUp($this->admin, ['reason' => 'OpenAI is having an outage']), $this->headers)->assertSuccessful();
    expect(resolve(ProviderPauses::class)->isPaused('openai'))->toBeTrue();

    $this->postJson(MODELS_API.'/providers/openai/resume', stepUp($this->admin, ['reason' => 'OpenAI recovered from it']), $this->headers)->assertSuccessful();
    expect(AiProviderPause::query()->count())->toBe(0);
});

it('answers every read-only insight', function (): void {
    foreach (['health', 'providers', 'byok', 'usage', 'usage/workspaces', 'usage/daily', 'margins', 'prices', 'providers/openai/impact'] as $path) {
        $this->getJson(MODELS_API."/{$path}", $this->headers)->assertOk();
    }
});

it('syncs a provider list, notices a price change, and imports a model switched off', function (): void {
    $list = fn (string $price): array => ['data' => [['id' => 'acme/large', 'name' => 'Acme Large', 'context_length' => 128000, 'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']], 'supported_parameters' => ['tools'], 'pricing' => ['prompt' => $price, 'completion' => '0.000004']]]];
    Http::fakeSequence('openrouter.ai/*')->push($list('0.000001'))->push($list('0.000002'));

    $this->postJson(MODELS_API.'/discovery/providers/openrouter/sync', ['reason' => 'Looking for new models'], $this->headers)->assertSuccessful();
    $listing = ProviderListing::query()->where('model_id', 'acme/large')->firstOrFail();
    expect($listing->context_window)->toBe(128000);

    $this->postJson(MODELS_API.'/discovery/providers/openrouter/sync', ['reason' => 'Looking for new models'], $this->headers)->assertSuccessful();
    expect(ProviderModelPriceChange::query()->count())->toBe(1);

    $this->postJson(MODELS_API.'/discovery/import/preview', ['ids' => [$listing->id]], $this->headers)->assertOk()->assertJsonCount(1, 'data.create');
    $this->postJson(MODELS_API.'/discovery/import', ['reason' => 'Adding Acme Large', 'ids' => [$listing->id], 'options' => ['mode' => 'create']], $this->headers)->assertSuccessful();

    $catalog = ModelCatalog::query()->whereKey($listing->refresh()->model_catalog_id)->firstOrFail();
    expect((bool) $catalog->getAttribute('is_active'))->toBeFalse()
        ->and(ModelRoute::query()->where('model_catalog_id', $catalog->id)->where('execution_model_id', 'acme/large')->exists())->toBeTrue();

    $this->getJson(MODELS_API.'/discovery/models?status=linked', $this->headers)->assertOk();
    $this->getJson(MODELS_API.'/discovery/facets', $this->headers)->assertOk();
});

it('ignores staged models and keeps the catalogue from roles that may only look', function (): void {
    $listing = ProviderListing::factory()->create();

    $this->postJson(MODELS_API.'/discovery/ignore', ['reason' => 'Not useful for us', 'ids' => [$listing->id]], $this->headers)->assertSuccessful();
    expect($listing->refresh()->ignored_at)->not->toBeNull();

    $viewer = superAdmin(SuperAdminRole::Viewer);
    $this->getJson(MODELS_API, superAdminHeaders($viewer))->assertOk();
    $this->postJson(MODELS_API, ['reason' => 'Should be refused', 'slug' => 'x', 'display_name' => 'X', 'brand' => 'x'], superAdminHeaders($viewer))->assertForbidden();
});

it('adds and changes a model route from the command line, and lists the catalogue', function (): void {
    $this->artisan('model-catalog:add-route', ['slug' => 'missing', 'provider' => 'openai', 'model' => 'gpt-x'])->assertFailed();
    $this->artisan('model-catalog:add-route', ['slug' => 'gpt-a', 'provider' => 'nowhere', 'model' => 'gpt-x'])->assertFailed();

    $this->artisan('model-catalog:add-route', ['slug' => 'gpt-a', 'provider' => 'openai', 'model' => 'gpt-x'])->assertSuccessful();
    $this->artisan('model-catalog:add-route', ['slug' => 'gpt-a', 'provider' => 'anthropic', 'model' => 'claude-x', '--priority' => 0])->assertSuccessful();
    $this->artisan('model-catalog:add-route', ['slug' => 'gpt-a', 'provider' => 'openai', 'model' => 'gpt-x', '--disabled' => true])->assertSuccessful();

    expect($this->model->routes()->orderBy('priority')->get(['execution_provider', 'priority', 'is_enabled'])->map(fn (ModelRoute $route): string => "{$route->execution_provider}:{$route->priority}:".(int) $route->is_enabled)->all())
        ->toBe(['anthropic:0:1', 'openai:1:0']);
    $this->artisan('model-catalog:list')->expectsOutputToContain('[0] anthropic:claude-x: on')->expectsOutputToContain('[1] openai:gpt-x: off')->assertSuccessful();
});

it('fails the model doctor while an active model has no route that runs', function (): void {
    $this->model->update(['is_active' => true]);

    $this->artisan('model-catalog:doctor')->expectsOutputToContain('no_enabled_route')->assertFailed();
});

it('fails the price check while a route the platform pays for has no verified price, and benchmarks planning', function (): void {
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    $this->model->update(['is_active' => true]);
    $this->model->routes()->create(['execution_provider' => 'openai', 'execution_model_id' => 'gpt-x', 'priority' => 0, 'is_enabled' => true]);
    $price = ModelPrice::query()->create(['provider' => 'openai', 'model_id' => 'gpt-x', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);

    $this->artisan('model-prices:check')->expectsOutputToContain('openai:gpt-x')->assertFailed();

    $price->update(['status' => 'verified']);
    $this->artisan('model-prices:check')->expectsOutputToContain('has a verified price')->assertSuccessful();
    $this->artisan('models:bench-routing', ['--iterations' => 10])->expectsOutputToContain('1 model(s), 10 call(s) per case.')->assertSuccessful();
});

it('counts the calls an endpoint\'s limits turn away today', function (): void {
    $endpoint = AiEndpoint::query()->create(['slug' => 'local-llm', 'name' => 'Local', 'base_url' => 'https://llm.example.com/v1', 'is_enabled' => true, 'total_requests_per_minute' => 1]);
    $limiter = resolve(EndpointRateLimiter::class);

    expect($limiter->attempt('local-llm', 'w1'))->toBeNull()
        ->and($limiter->attempt('local-llm', 'w1'))->toBeInt()
        ->and($endpoint->rejectedToday())->toBe(1);
});

it('retries a dropped connection to an AI provider twice, backing off, but never other hosts', function (): void {
    $provider = new GuzzleRequest('POST', 'https://api.anthropic.com/v1/messages');
    $other = new GuzzleRequest('POST', 'https://example.com/hook');
    $dropped = new ConnectException('Connection refused', $provider);

    expect(RetriesProviderConnections::shouldRetry(0, $provider, $dropped))->toBeTrue()
        ->and(RetriesProviderConnections::shouldRetry(2, $provider, $dropped))->toBeFalse()
        ->and(RetriesProviderConnections::shouldRetry(0, $other, new ConnectException('Connection refused', $other)))->toBeFalse()
        ->and(RetriesProviderConnections::shouldRetry(0, $provider, null))->toBeFalse()
        ->and([RetriesProviderConnections::delayMilliseconds(1), RetriesProviderConnections::delayMilliseconds(2)])->toBe([500, 1500]);
});
