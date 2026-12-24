<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RecapAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Ai\Tools\Runtime\ReadToolResultTool;
use App\Enums\Runtime\MessageRole;
use App\Enums\Runtime\TurnStatus;
use App\Models\Ai\ModelCatalog;
use App\Models\Billing\CreditTransaction;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Context\Transcript;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;
use Tests\Fakes\FakeSessionHost;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'runtime-test-model', 'display_name' => 'Test', 'brand' => 'anthropic', 'is_active' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);

    $this->host = new FakeSessionHost;
    resolve(SessionHosts::class)->register($this->host);
    $this->workspace = Workspace::factory()->create();
    $this->session = Session::query()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->workspace->owner_id, 'host' => 'fake_host']);
});

/** Add a finished exchange to the session. */
function exchange(Session $session, string $question, string $answer, ?array $calls = null, ?array $results = null): void
{
    $session->messages()->create(['role' => MessageRole::User, 'content' => $question]);
    $session->messages()->create(['role' => MessageRole::Assistant, 'content' => $answer, 'tool_calls' => $calls, 'tool_results' => $results]);
}

it('remembers a fact through the tool and puts it into later instructions', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'remember', ['key' => 'preferred_name', 'value' => 'Jay']), 'Noted.', 'Hi Jay.']);
    $loop = resolve(TurnLoop::class);

    $loop->send($this->session, 'Call me Jay');
    expect(Memory::query()->sole()->only(['scope', 'user_id', 'key', 'value']))->toBe(['scope' => 'fake:memory', 'user_id' => $this->workspace->owner_id, 'key' => 'preferred_name', 'value' => 'Jay']);

    $loop->send($this->session, 'Hello');
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Hello' && str_contains($prompt->agent->instructions(), '- preferred_name: Jay'));
});

it('gives memory tools only to hosts that keep memory, and recall only past what instructions show', function (): void {
    config()->set('runtime.memory.injected_memories', 1);
    $turn = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Queued]);
    $names = fn (): array => array_map(fn (object $tool): string => $tool->name(), resolve(ToolRegistry::class)->forTurn($turn, $this->host));

    expect($names())->toBe(['send_note', 'echo', 'read_tool_result', 'remember', 'forget']);

    foreach (['a', 'b'] as $key) {
        Memory::query()->create(['workspace_id' => $this->workspace->id, 'scope' => 'fake:memory', 'user_id' => $this->workspace->owner_id, 'key' => $key, 'value' => 'v']);
    }

    expect($names())->toContain('recall_memories');

    $this->host->memoryScope = null;
    expect($names())->toBe(['send_note', 'echo', 'read_tool_result']);
});

it('replays earlier tool calls, cuts long results short with a pointer, and drops questions nobody answered', function (): void {
    config()->set('runtime.context.replayed_result_chars', 10);
    $long = str_repeat('x', 50);
    exchange($this->session, 'look it up', 'Found it.', [['id' => 'call_9', 'name' => 'echo', 'arguments' => ['text' => 'a']]], [['id' => 'call_9', 'name' => 'echo', 'arguments' => [], 'result' => $long]]);
    $this->session->messages()->create(['role' => MessageRole::User, 'content' => 'never answered']);
    exchange($this->session, 'and now', 'Done.');

    $history = resolve(Transcript::class)->for($this->session, 100_000);

    expect(array_map(fn (object $message): string => $message::class, $history))->toBe([UserMessage::class, AssistantMessage::class, ToolResultMessage::class, AssistantMessage::class, UserMessage::class, AssistantMessage::class])
        ->and($history[2]->toolResults->first()->result)->toContain('read_tool_result with tool_call_id "call_9"');

    $turn = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Completed]);
    $turn->toolCalls()->create(['session_id' => $this->session->id, 'tool_call_id' => 'call_9', 'tool' => 'echo', 'result' => $long, 'status' => 'succeeded']);

    expect(new ReadToolResultTool($this->session)->handle(new Request(['tool_call_id' => 'call_9'])))->toContain($long);
});

it('keeps only the newest history that fits the token budget', function (): void {
    exchange($this->session, str_repeat('old ', 300), 'old answer');
    exchange($this->session, 'new', 'new answer');

    expect(resolve(Transcript::class)->for($this->session, 10))->toHaveCount(2);
});

it('summarizes a long session into a recap the next turns are told about', function (): void {
    config()->set('runtime.context.compact_after_messages', 4);
    config()->set('runtime.context.keep_recent_messages', 2);
    foreach (range(1, 3) as $index) {
        exchange($this->session, "question {$index}", "answer {$index}");
    }

    RecapAgent::fake(['They asked three questions.']);
    RuntimeAgent::fake(['Answer four.']);

    resolve(TurnLoop::class)->send($this->session, 'question 4');

    $recap = $this->session->messages()->where('role', MessageRole::Recap)->sole();
    expect($recap->content)->toBe('They asked three questions.')
        ->and($this->session->messages()->where('compacted_into_id', $recap->id)->count())->toBe(4);
    RuntimeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'They asked three questions.') && count($prompt->agent->messages()) === 2);
    // The summary and the reply are each charged.
    expect(CreditTransaction::query()->count())->toBe(2);
});

it('pairs each reply with its own question when messages queued behind a running turn', function (): void {
    $ask = fn (string $text): array => (function () use ($text): array {
        $message = $this->session->messages()->create(['role' => MessageRole::User, 'content' => $text]);
        $turn = $this->session->turns()->create(['user_message_id' => $message->id, 'status' => TurnStatus::Waiting]);
        $message->forceFill(['turn_id' => $turn->id])->save();

        return [$message, $turn];
    })();
    [$a, $turnA] = $ask('Question A');
    [$b, $turnB] = $ask('Question B');
    [$c] = $ask('Question C');
    $this->session->messages()->create(['turn_id' => $turnA->id, 'role' => MessageRole::Assistant, 'content' => 'Answer A']);

    $forB = array_map(fn (object $message): string => $message->content, resolve(Transcript::class)->for($this->session, 100_000, $b->id));
    $this->session->messages()->create(['turn_id' => $turnB->id, 'role' => MessageRole::Assistant, 'content' => 'Answer B']);
    $forC = array_map(fn (object $message): string => $message->content, resolve(Transcript::class)->for($this->session, 100_000, $c->id));

    expect($forB)->toBe(['Question A', 'Answer A'])
        ->and($forC)->toBe(['Question A', 'Answer A', 'Question B', 'Answer B']);
});

it('keeps what a failed turn was asked in the history', function (): void {
    $message = $this->session->messages()->create(['role' => MessageRole::User, 'content' => 'send the report']);
    $turn = $this->session->turns()->create(['user_message_id' => $message->id, 'status' => TurnStatus::Failed]);
    $message->forceFill(['turn_id' => $turn->id])->save();

    $history = resolve(Transcript::class)->for($this->session, 100_000);

    expect(array_map(fn (object $message): string => $message::class, $history))->toBe([UserMessage::class, AssistantMessage::class])
        ->and($history[0]->content)->toBe('send the report');
});
