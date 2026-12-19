<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.providers.openai', ['driver' => 'openai', 'key' => 'platform-openai']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $this->workspace = Workspace::factory()->create();
    $this->context = new NodeContext($this->workspace->id, $this->workspace->owner_id, runId: (string) str()->uuid());
    $this->model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $this->model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
});

/** Make Anthropic reply with each text in turn. */
function claudeSays(string ...$texts): void
{
    $sequence = Http::fakeSequence('api.anthropic.com/*');

    foreach ($texts as $text) {
        $sequence->push([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x', 'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
        ]);
    }
}

it('asks the workspace default model, reads a fenced json reply, and logs the call against the run without charging it', function (): void {
    WorkspaceModelSettings::query()->create(['workspace_id' => $this->workspace->id, 'default_model_catalog_id' => $this->model->id]);
    claudeSays("Sure:\n```json\n{\"email\": \"ana@example.com\"}\n```");

    $output = resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => 'Find the email', 'response_format' => 'json']);

    expect($output['json'])->toBe(['email' => 'ana@example.com'])
        ->and($output['usage'])->toMatchArray(['input_tokens' => 120, 'output_tokens' => 30, 'provider' => 'anthropic', 'model' => 'claude-x', 'own_key' => false])
        ->and(AiCallEvent::query()->sole()->only(['run_id', 'feature']))->toBe(['run_id' => $this->context->runId, 'feature' => 'workflow_step'])
        ->and(CreditTransaction::query()->count())->toBe(0)
        ->and(resolve(CreditMeter::class)->nodeRun('ask_ai', [...$output['usage'], 'own_key' => true]))->toBe(1);
});

it('sorts text into one of the categories, spelled as given, and refuses one outside them', function (): void {
    $classify = resolve(NodeRegistry::class)->resolve('ai_classify');
    $config = ['text' => 'My card was charged twice', 'categories' => "Billing\nBug", 'model_catalog_slug' => 'claude'];

    claudeSays('{"label": "billing", "confidence": 1.4, "reason": "A charge."}', '{"label": "refund", "confidence": 0.9, "reason": "A charge."}');
    expect($classify->execute($this->context, $config))->toMatchArray(['label' => 'Billing', 'result' => 'Billing', 'confidence' => 1.0]);

    expect(fn (): array => $classify->execute($this->context, $config))->toThrow(RuntimeException::class, 'not in your list');
});

it('refuses an internal model written into a step', function (): void {
    ModelCatalog::query()->create(['slug' => 'secret', 'display_name' => 'Secret', 'brand' => 'acme', 'is_active' => true, 'is_internal' => true]);

    expect(fn (): array => resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => 'Hi', 'model_catalog_slug' => 'secret']))
        ->toThrow(InvalidArgumentException::class, "model isn't available");
    Http::assertNothingSent();
});

it('speaks text on the platform audio provider and logs it as audio', function (): void {
    Http::fake(['api.openai.com/*' => Http::response('ID3-fake-mp3', 200, ['Content-Type' => 'audio/mpeg'])]);

    $output = resolve(NodeRegistry::class)->resolve('ai_speech')->execute($this->context, ['text' => 'Hello there']);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.openai.com') && $request->hasHeader('Authorization', 'Bearer platform-openai'));
    expect($output['file']['mime_type'])->toBe('audio/mpeg')
        ->and($output['usage']['provider'])->toBe('openai')
        ->and(AiCallEvent::query()->sole()->kind->value)->toBe('audio');
});
