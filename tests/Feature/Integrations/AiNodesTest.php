<?php

declare(strict_types=1);

use App\Data\Integrations\NodeContext;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Integrations\Nodes\AiAutomation\AiNode;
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

/** Determine whether a request to Anthropic carried the text in its prompt or instructions. */
function claudeWasAsked(string ...$texts): void
{
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.anthropic.com') && array_all($texts, fn (string $text): bool => str_contains((string) json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $text)));
}

it('runs the provider and model an older step names when it has no catalogue model', function (): void {
    claudeSays('ok');

    $output = resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => 'Say hi', 'provider' => 'anthropic', 'model' => 'claude-legacy']);

    expect($output['text'])->toBe('ok');
    Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-legacy');
});

it('runs the catalogue model a step names through its route', function (): void {
    claudeSays('ok');

    resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => 'Say hi', 'model_catalog_slug' => 'claude']);

    Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-x');
});

it('describes every ai step in ai automation with its usage as output', function (): void {
    foreach (['ask_ai', 'ai_classify', 'ai_extract', 'ai_summarize', 'ai_translate', 'ai_sentiment', 'ai_rewrite', 'ai_score'] as $type) {
        $node = resolve(NodeRegistry::class)->descriptor($type);

        expect(resolve(NodeRegistry::class)->resolve($type))->toBeInstanceOf(AiNode::class)
            ->and($node?->category)->toBe('ai-automation')
            ->and($node->outputSchema['properties'] ?? [])->toHaveKey('usage');
    }
});

it('reads a json reply even when the model wraps it in a code fence or preamble', function (): void {
    expect(AiNode::decodeJson("```json\n{\"a\": 1}\n```"))->toBe(['a' => 1])
        ->and(AiNode::decodeJson('Sure! Here you go: {"a": {"b": 2}} Hope that helps.'))->toBe(['a' => ['b' => 2]])
        ->and(AiNode::decodeJson('[1, 2]'))->toBeNull()
        ->and(AiNode::decodeJson('not json'))->toBeNull();
});

it('fails ask ai in json mode when the reply is not json', function (): void {
    claudeSays('Sorry, I cannot.');

    expect(fn (): array => resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => 'Hi', 'response_format' => 'json', 'model_catalog_slug' => 'claude']))->toThrow(RuntimeException::class);
});

it('classifies into one of the categories it was given, and needs at least two', function (): void {
    claudeSays('{"label": "Billing", "confidence": 0.93, "reason": "Mentions a double charge."}');
    $classify = resolve(NodeRegistry::class)->resolve('ai_classify');

    expect($classify->execute($this->context, ['text' => 'I was charged twice this month', 'categories' => ['billing', 'bug', 'how-to'], 'model_catalog_slug' => 'claude']))
        ->toMatchArray(['label' => 'billing', 'result' => 'billing', 'confidence' => 0.93])
        ->and(fn (): array => $classify->execute($this->context, ['text' => 'hello', 'categories' => ['only'], 'model_catalog_slug' => 'claude']))->toThrow(RuntimeException::class, 'at least two categories');
    claudeWasAsked('billing, bug, how-to', 'charged twice');
});

it('allows other only when asked', function (): void {
    claudeSays('{"label": "other", "confidence": 0.4}');

    expect(resolve(NodeRegistry::class)->resolve('ai_classify')->execute($this->context, ['text' => 'hello', 'categories' => ['a', 'b'], 'allow_other' => true, 'model_catalog_slug' => 'claude'])['label'])->toBe('other');
});

it('extracts each field on its own and names the ones the text lacks', function (): void {
    claudeSays('{"name": "Ada", "company": "Initech", "phone": ""}');

    expect(resolve(NodeRegistry::class)->resolve('ai_extract')->execute($this->context, [
        'text' => 'Hi, I am Ada from Initech. Please send the quote.',
        'fields' => ['name' => 'the sender', 'company' => 'their company', 'phone' => 'their phone number'],
        'model_catalog_slug' => 'claude',
    ]))->toMatchArray([
        'name' => 'Ada',
        'company' => 'Initech',
        'phone' => null,
        'data' => ['name' => 'Ada', 'company' => 'Initech', 'phone' => null],
        'missing' => ['phone'],
    ]);
});

it('refuses extract field names that clash with its own output or are not safe keys', function (array $fields, string $message): void {
    expect(fn (): array => resolve(NodeRegistry::class)->resolve('ai_extract')->execute($this->context, ['text' => 'x', 'fields' => $fields, 'model_catalog_slug' => 'claude']))->toThrow(RuntimeException::class, $message);

    Http::assertNothingSent();
})->with([
    'clashes' => [['usage' => 'the usage'], 'own output'],
    'unsafe' => [['bad name' => 'x'], 'letters, numbers and underscores'],
    'none' => [[], 'at least one field'],
]);

it('summarizes in the chosen style and length', function (): void {
    claudeSays("  The summary.  \n");

    expect(resolve(NodeRegistry::class)->resolve('ai_summarize')->execute($this->context, ['text' => 'A long report.', 'style' => 'executive', 'length' => 'short', 'focus' => 'risks', 'model_catalog_slug' => 'claude'])['summary'])->toBe('The summary.');
    claudeWasAsked('executive summary', '2 to 3 sentences', 'risks');
});

it('translates and reports the language', function (): void {
    claudeSays('Hola {{name}}');

    expect(resolve(NodeRegistry::class)->resolve('ai_translate')->execute($this->context, ['text' => 'Hello {{name}}', 'target_language' => 'Spanish', 'tone' => 'formal', 'model_catalog_slug' => 'claude']))
        ->toMatchArray(['translation' => 'Hola {{name}}', 'target_language' => 'Spanish']);
    claudeWasAsked('into Spanish', 'formal');
});

it('reads sentiment, clamps the score and falls back to neutral for an unknown value', function (): void {
    claudeSays('{"sentiment": "Positive", "score": 4, "emotions": ["Delight", "joy", "pride", "extra"], "reason": "Enthusiastic."}', '{"sentiment": "ecstatic", "score": -9}');
    $sentiment = resolve(NodeRegistry::class)->resolve('ai_sentiment');

    expect($sentiment->execute($this->context, ['text' => 'Love it', 'model_catalog_slug' => 'claude']))->toMatchArray(['sentiment' => 'positive', 'result' => 'positive', 'score' => 1.0, 'emotions' => ['delight', 'joy', 'pride']])
        ->and($sentiment->execute($this->context, ['text' => 'meh', 'model_catalog_slug' => 'claude']))->toMatchArray(['sentiment' => 'neutral', 'score' => -1.0]);
});

it('rewrites with the chosen goal', function (): void {
    claudeSays('Your order is delayed, and we apologise.');

    expect(resolve(NodeRegistry::class)->resolve('ai_rewrite')->execute($this->context, ['text' => 'ur order is late sorry', 'goal' => 'formal', 'audience' => 'enterprise buyers', 'model_catalog_slug' => 'claude'])['text'])
        ->toBe('Your order is delayed, and we apologise.');
    claudeWasAsked('formal tone', 'enterprise buyers');
});

it('turns a score into a verdict by fixed thresholds, not by what the model says', function (int $score, string $verdict): void {
    claudeSays((string) json_encode(['score' => $score, 'strengths' => ['Senior'], 'gaps' => ['No budget']]));

    expect(resolve(NodeRegistry::class)->resolve('ai_score')->execute($this->context, ['text' => 'A lead', 'criteria' => 'Is a decision maker', 'model_catalog_slug' => 'claude']))
        ->toMatchArray(['score' => min($score, 10), 'max_score' => 10, 'verdict' => $verdict, 'result' => $verdict, 'strengths' => ['Senior'], 'gaps' => ['No budget']]);
})->with([
    'strong' => [8, 'strong'],
    'edge of strong' => [7, 'strong'],
    'moderate' => [5, 'moderate'],
    'edge of weak' => [4, 'moderate'],
    'weak' => [3, 'weak'],
    'above the scale is capped' => [14, 'strong'],
]);

it('scores on the scale and thresholds the member sets', function (): void {
    claudeSays('{"score": 80}');

    expect(resolve(NodeRegistry::class)->resolve('ai_score')->execute($this->context, ['text' => 'A lead', 'criteria' => 'x', 'max_score' => 100, 'strong_from' => 90, 'weak_below' => 50, 'model_catalog_slug' => 'claude']))
        ->toMatchArray(['score' => 80, 'percent' => 80, 'verdict' => 'moderate']);
});

it('refuses empty or oversized text instead of calling the model', function (): void {
    expect(fn (): array => resolve(NodeRegistry::class)->resolve('ai_summarize')->execute($this->context, ['text' => "   \n"]))->toThrow(InvalidArgumentException::class, 'is empty')
        ->and(fn (): array => resolve(NodeRegistry::class)->resolve('ai_summarize')->execute($this->context, ['text' => str_repeat('a', 100001)]))->toThrow(InvalidArgumentException::class, 'too long')
        ->and(fn (): array => resolve(NodeRegistry::class)->resolve('ask_ai')->execute($this->context, ['prompt' => ' ']))->toThrow(InvalidArgumentException::class, 'is empty');

    Http::assertNothingSent();
});
