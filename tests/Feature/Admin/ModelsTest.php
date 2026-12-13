<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelPriceVersion;
use App\Services\Ai\Routing\ProviderPauses;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const MODELS_API = '/api/super-admin/v1/models';

beforeEach(function (): void {
    $this->admin = superAdmin();
    $this->headers = superAdminHeaders($this->admin);
});

it('adds a model with a route and retires it for a replacement', function (): void {
    $id = $this->postJson(MODELS_API, ['slug' => 'acme-large', 'display_name' => 'Acme Large', 'brand' => 'Acme'], $this->headers)->assertCreated()->json('data.id');
    $this->postJson(MODELS_API."/{$id}/routes", ['execution_provider' => 'openrouter', 'execution_model_id' => 'acme/large'], $this->headers)->assertCreated();

    ModelCatalog::query()->create(['slug' => 'acme-xl', 'display_name' => 'Acme XL', 'brand' => 'Acme']);
    $this->patchJson(MODELS_API."/{$id}", ['retires_at' => now()->addWeek()->toIso8601String(), 'replacement_slug' => 'acme-xl'], $this->headers)->assertOk()->assertJsonPath('data.replacement_slug', 'acme-xl');
    $this->getJson(MODELS_API."/{$id}", $this->headers)->assertOk()->assertJsonCount(1, 'data.routes');
});

it('sets a price as a new version, keeping the old one closed', function (): void {
    $price = ['provider' => 'anthropic', 'model_id' => 'claude-x', 'input_per_mtok' => 3, 'output_per_mtok' => 15, 'source' => 'provider_list'];

    $this->postJson(MODELS_API.'/prices', stepUp($this->admin, $price), $this->headers)->assertOk();
    $this->postJson(MODELS_API.'/prices', stepUp($this->admin, [...$price, 'output_per_mtok' => 12]), $this->headers)->assertOk()->assertJsonPath('data.output_per_mtok', 12);

    expect(ModelPriceVersion::query()->count())->toBe(2)
        ->and(ModelPriceVersion::query()->whereNull('effective_to')->value('version'))->toBe(2);
});

it('refuses an endpoint that points at a private address', function (): void {
    $this->postJson(MODELS_API.'/endpoints', ['slug' => 'local', 'name' => 'Local', 'base_url' => 'https://10.0.0.5/v1'], $this->headers)->assertUnprocessable();
    $this->postJson(MODELS_API.'/endpoints', ['slug' => 'box', 'name' => 'Box', 'base_url' => 'https://user:pw@8.8.8.8/v1'], $this->headers)->assertUnprocessable();
    $this->postJson(MODELS_API.'/endpoints', ['slug' => 'public', 'name' => 'Public', 'base_url' => 'https://8.8.8.8/v1', 'api_key' => 'sk-1'], $this->headers)->assertCreated()->assertJsonMissingPath('data.api_key');
});

it('pauses a provider for routing and resumes it', function (): void {
    $this->postJson(MODELS_API.'/providers/openai/pause', ['reason' => 'OpenAI is having an outage'], $this->headers)->assertCreated();
    expect(resolve(ProviderPauses::class)->isPaused('openai'))->toBeTrue();

    $this->deleteJson(MODELS_API.'/providers/openai/pause', ['reason' => 'OpenAI recovered from it'], $this->headers)->assertNoContent();
    expect(AiProviderPause::query()->count())->toBe(0);
});

it('keeps model changes from roles that may only look', function (): void {
    $viewer = superAdmin(SuperAdminRole::Viewer);

    $this->getJson(MODELS_API, superAdminHeaders($viewer))->assertOk();
    $this->getJson(MODELS_API.'/providers', superAdminHeaders($viewer))->assertOk();
    $this->postJson(MODELS_API, ['slug' => 'x', 'display_name' => 'X', 'brand' => 'X'], superAdminHeaders($viewer))->assertForbidden();
});
