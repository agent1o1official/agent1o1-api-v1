<?php

declare(strict_types=1);

use App\Data\Ai\AiCallOutcome;
use App\Data\Ai\AiCallRequest;
use App\Enums\Ai\AiCallStatus;
use App\Enums\Ai\AiProviderCredentialStatus;
use App\Enums\Ai\PlatformKeyUsage;
use App\Exceptions\Billing\CostLimitReached;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceAiKeyPolicy;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Billing\Guardrails\CostGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Responses\AgentResponse;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    config()->set('billing.guardrails.enabled', true);
    $this->workspace = Workspace::factory()->create();
    $model = ModelCatalog::query()->create(['slug' => 'claude', 'display_name' => 'Claude', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
});

/** Answer like the Anthropic messages API. */
function anthropicReply(int $inputTokens = 1000, int $outputTokens = 500): array
{
    return [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-x',
        'content' => [['type' => 'text', 'text' => 'Hello there']],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => $inputTokens, 'output_tokens' => $outputTokens],
    ];
}

/** Ask the test model through the call wrapper. */
function askClaude(Workspace $workspace): AiCallOutcome
{
    return resolve(AiCalls::class)->run(
        new AiCallRequest($workspace, 'drafting', userId: $workspace->owner_id, model: 'claude'),
        fn (array $providers): AgentResponse => new AnonymousAgent('Be brief.', [], [])->prompt('Hi', provider: $providers),
    );
}

it('logs the call with what it cost the platform, and charges the workspace once', function (): void {
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicReply())]);

    $outcome = askClaude($this->workspace);
    $event = AiCallEvent::query()->sole();
    $transaction = CreditTransaction::query()->sole();

    expect($outcome->result->text)->toBe('Hello there')
        ->and($outcome->usage->inputTokens)->toBe(1000)
        ->and($event->only(['workspace_id', 'feature', 'call_id', 'provider', 'model', 'own_key', 'input_tokens', 'output_tokens']))->toBe([
            'workspace_id' => $this->workspace->id, 'feature' => 'drafting', 'call_id' => $outcome->callId, 'provider' => 'anthropic',
            'model' => 'claude-x', 'own_key' => false, 'input_tokens' => 1000, 'output_tokens' => 500,
        ])
        ->and($event->provider_cost_usd)->toBeGreaterThan(0)
        ->and($outcome->credits)->toBeGreaterThan(0)
        ->and($transaction->credits)->toBe($outcome->credits)
        ->and($transaction->source_id)->toBe($event->id);
});

it('tries the workspace key first, fails over to the platform, and charges only the call that answered', function (): void {
    WorkspaceAiKeyPolicy::query()->create(['workspace_id' => $this->workspace->id, 'platform_usage' => PlatformKeyUsage::Fallback]);
    $key = AiProviderCredential::query()->create([
        'workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'execution_provider' => 'anthropic',
        'data' => ['api_key' => 'sk-workspace-key-1234'], 'key_hint' => 'sk-w…1234', 'validation_status' => AiProviderCredentialStatus::Valid,
    ]);
    Http::fakeSequence('api.anthropic.com/*')
        ->push(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'Slow down sk-workspace-key-1234']], 429)
        ->push(anthropicReply());

    $outcome = askClaude($this->workspace);
    $calls = AiCallEvent::query()->oldest('occurred_at')->get()->keyBy(fn (AiCallEvent $event): string => $event->status->value);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-api-key', 'sk-workspace-key-1234'));
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-api-key', 'platform-anthropic'));
    expect($calls->keys()->sort()->values()->all())->toBe([AiCallStatus::FailedOver->value, AiCallStatus::Ok->value])
        ->and($calls[AiCallStatus::FailedOver->value]->only(['own_key', 'ai_provider_credential_id', 'provider']))->toBe(['own_key' => true, 'ai_provider_credential_id' => $key->id, 'provider' => 'anthropic'])
        ->and($calls[AiCallStatus::FailedOver->value]->error_message)->not->toContain('sk-workspace-key-1234')
        ->and($calls[AiCallStatus::Ok->value]->own_key)->toBeFalse()
        ->and(CreditTransaction::query()->sole()->credits)->toBe($outcome->credits);
});

it('charges a call on the workspace key only its compute and fee, and logs no platform cost', function (): void {
    AiProviderCredential::query()->create([
        'workspace_id' => $this->workspace->id, 'created_by' => $this->workspace->owner_id, 'execution_provider' => 'anthropic',
        'data' => ['api_key' => 'sk-workspace-key-1234'], 'key_hint' => 'sk-w…1234', 'validation_status' => AiProviderCredentialStatus::Valid,
    ]);
    Http::fake(['api.anthropic.com/*' => Http::response(anthropicReply(200_000, 50_000))]);

    $outcome = askClaude($this->workspace);
    $event = AiCallEvent::query()->sole();
    $platform = resolve(CreditMeter::class)->chatTurn(['input_tokens' => 200_000, 'output_tokens' => 50_000, 'provider' => 'anthropic', 'model' => 'claude-x']);

    expect($event->own_key)->toBeTrue()
        ->and($event->provider_cost_usd)->toBe(0.0)
        ->and($event->price_status)->toBe('own_key')
        ->and($outcome->credits)->toBeLessThan($platform['total']);
});

it('refuses to start past a spend limit, counting what calls on platform keys cost', function (): void {
    config()->set('billing.guardrails.kill_switch', 'everyone');

    expect(fn (): AiCallOutcome => askClaude($this->workspace))->toThrow(CostLimitReached::class);
    Http::assertNothingSent();

    config()->set('billing.guardrails.kill_switch', 'off');
    config()->set('billing.guardrails.platform_daily_budget_usd', 10);
    config()->set('billing.guardrails.platform_hard_stop_ratio', 1.0);
    AiCallEvent::query()->create(['occurred_at' => now(), 'feature' => 'drafting', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude-x', 'status' => 'ok', 'provider_cost_usd' => 12, 'price_status' => 'verified']);
    AiCallEvent::query()->create(['occurred_at' => now(), 'feature' => 'drafting', 'kind' => 'text', 'provider' => 'anthropic', 'model' => 'claude-x', 'own_key' => true, 'status' => 'ok', 'provider_cost_usd' => 0, 'price_status' => 'own_key']);

    expect(fn () => resolve(CostGuard::class)->assertCanStart($this->workspace))->toThrow(CostLimitReached::class, 'very high demand');
});

it('keeps the platform\'s own key out of a failed call\'s stored error, even when it isn\'t key-shaped', function (): void {
    config()->set('ai.providers.anthropic.key', 'plainplatformsecret42');
    Http::fake(['api.anthropic.com/*' => Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'Bad credential plainplatformsecret42']], 401)]);

    rescue(fn (): AiCallOutcome => askClaude($this->workspace), report: false);

    expect(AiCallEvent::query()->sole()->error_message)->not->toBeNull()->not->toContain('plainplatformsecret42');
});
