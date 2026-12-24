<?php

declare(strict_types=1);

use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnActivity;
use App\Events\Runtime\TurnChanged;
use App\Events\Runtime\TurnFinished;
use App\Models\Ai\ModelCatalog;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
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
    $this->base = "/api/v1/workspaces/{$this->workspace->id}/runtime";
    Passport::actingAs($this->workspace->owner);
});

it('runs a turn with the host tools, streams it and logs each tool call', function (): void {
    Event::fake([TurnActivity::class, TurnChanged::class]);
    RuntimeAgent::fake([new ToolCall('call_1', 'echo', ['text' => 'hi']), 'Done: it echoed hi.']);

    $turn = resolve(TurnLoop::class)->send($this->session, 'Say hi through the tool');

    expect($turn->status)->toBe(TurnStatus::Completed)
        ->and($turn->replyMessage->content)->toBe('Done: it echoed hi.')
        ->and($turn->model)->toBe('runtime-test-model')
        ->and($turn->toolCalls()->sole()->only(['tool', 'result']))->toBe(['tool' => 'echo', 'result' => 'echo: hi'])
        ->and($this->session->refresh()->title)->toBe('Say hi through the tool');

    Event::assertDispatched(TurnActivity::class, fn (TurnActivity $event): bool => $event->type === 'tool-finished' && $event->payload['successful'] === true);
    Event::assertDispatched(TurnActivity::class, fn (TurnActivity $event): bool => $event->type === 'delta');
    Event::assertDispatched(TurnChanged::class, fn (TurnChanged $event): bool => $event->turn['status'] === 'completed' && $event->broadcastOn()[0]->name === "private-fake.{$this->session->id}");

    $this->getJson("{$this->base}/sessions/{$this->session->id}")->assertOk()->assertJsonCount(2, 'data.session.messages');
    $this->getJson("{$this->base}/turns/{$turn->id}")->assertOk()->assertJsonPath('data.turn.tool_calls.0.status', 'succeeded');
});

it('streams the model\'s reasoning before its answer and keeps it with the reply', function (): void {
    Event::fake([TurnActivity::class, TurnChanged::class]);
    RuntimeAgent::fake([AgentResponse::fakeWithReasoning('First I check the calendar.', 'You are free at noon.')]);

    $turn = resolve(TurnLoop::class)->send($this->session, 'When am I free?');

    expect($turn->replyMessage->content)->toBe('You are free at noon.')
        ->and($turn->replyMessage->meta['reasoning'] ?? null)->toBe('First I check the calendar.');
    Event::assertDispatched(TurnActivity::class, fn (TurnActivity $event): bool => $event->type === 'reasoning' && $event->broadcastAs() === 'runtime.reasoning' && str_contains((string) $event->payload['delta'], 'calendar'));
});

it('queues a message behind the running turn and starts it when the session frees up', function (): void {
    RuntimeAgent::fake(['Second answer.']);
    $running = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'first'])->id, 'status' => TurnStatus::Running]);

    $waiting = resolve(TurnLoop::class)->send($this->session, 'second');
    expect($waiting->status)->toBe(TurnStatus::Waiting);

    $running->forceFill(['status' => TurnStatus::Completed])->save();
    resolve(TurnLoop::class)->startNext($this->session);

    expect($waiting->refresh()->status)->toBe(TurnStatus::Completed)
        ->and($waiting->replyMessage->content)->toBe('Second answer.');
});

it('stops a turn with the ones waiting behind it, and refuses one already finished', function (): void {
    $message = fn (string $text): string => $this->session->messages()->create(['role' => 'user', 'content' => $text])->id;
    $queued = $this->session->turns()->create(['user_message_id' => $message('a'), 'status' => TurnStatus::Queued]);
    $waiting = $this->session->turns()->create(['user_message_id' => $message('b'), 'status' => TurnStatus::Waiting]);
    $done = $this->session->turns()->create(['user_message_id' => $message('c'), 'status' => TurnStatus::Completed]);

    $this->postJson("{$this->base}/turns/{$queued->id}/cancel")->assertOk()->assertJsonPath('data.turn.status', 'cancelled');
    expect($waiting->refresh()->status)->toBe(TurnStatus::Cancelled);
    $this->postJson("{$this->base}/turns/{$done->id}/cancel")->assertConflict();
});

it('fails a turn whose model cannot be routed with a reason safe to show', function (): void {
    $this->host->model = 'missing-model';

    $turn = resolve(TurnLoop::class)->send($this->session, 'hello');

    expect($turn->status)->toBe(TurnStatus::Failed)
        ->and($turn->error_code?->value)->toBe('model_unavailable')
        ->and($turn->replyMessage)->toBeNull();
});

it('fails turns left running by a dead worker', function (): void {
    $turn = $this->session->turns()->create(['user_message_id' => $this->session->messages()->create(['role' => 'user', 'content' => 'x'])->id, 'status' => TurnStatus::Running]);
    Turn::query()->whereKey($turn->id)->update(['updated_at' => now()->subHour()]);

    $this->artisan('runtime:fail-stale-turns')->assertSuccessful();

    expect($turn->refresh()->status)->toBe(TurnStatus::Failed)->and($turn->error_code?->value)->toBe('stale');
});

it('shows sessions only to whom the host allows, within the workspace', function (): void {
    $this->host->allows = false;
    $this->getJson("{$this->base}/sessions/{$this->session->id}")->assertNotFound();

    $this->host->allows = true;
    $other = Workspace::factory()->create();
    Passport::actingAs($other->owner);
    $this->getJson("/api/v1/workspaces/{$other->id}/runtime/sessions/{$this->session->id}")->assertNotFound();
});

it('lets an app that lost its connection catch up on a reply, and only someone who can see the chat', function (): void {
    RuntimeAgent::fake([new ToolCall('call_1', 'echo', ['text' => 'hi']), 'Done: it echoed hi.']);
    $turn = resolve(TurnLoop::class)->send($this->session, 'Say hi through the tool');

    $all = $this->getJson("{$this->base}/turns/{$turn->id}/stream")->assertOk()->assertJsonPath('data.done', true)->assertJsonPath('data.truncated', false)->json('data');
    $events = collect($all['events']);

    expect($events->pluck('seq')->all())->toBe(range(1, $all['head']))
        ->and($events->pluck('data.seq')->all())->toBe(range(1, $all['head']))
        ->and($events->pluck('event')->all())->toContain('runtime.tool-started', 'runtime.tool-finished')
        ->and($events->where('event', 'runtime.delta')->pluck('data.delta')->implode(''))->toBe('Done: it echoed hi.');

    $this->getJson("{$this->base}/turns/{$turn->id}/stream?after_seq={$all['head']}")->assertOk()->assertJsonCount(0, 'data.events');

    $stranger = Workspace::factory()->create();
    Passport::actingAs($stranger->owner);
    $this->getJson("/api/v1/workspaces/{$stranger->id}/runtime/turns/{$turn->id}/stream")->assertNotFound();
});

it('shows how full a chat\'s memory is', function (): void {
    $empty = $this->getJson("{$this->base}/sessions/{$this->session->id}/context")->assertOk()->json('data.context');
    RuntimeAgent::fake([str_repeat('A long answer. ', 400)]);
    resolve(TurnLoop::class)->send($this->session, 'Tell me a lot');
    $full = $this->getJson("{$this->base}/sessions/{$this->session->id}/context")->assertOk()->json('data.context');

    expect($empty['parts']['conversation'])->toBe(0)
        ->and($full['parts']['conversation'])->toBeGreaterThan(1500)
        ->and($full['parts']['tools'])->toBeGreaterThan(0)
        ->and($full['used_tokens'])->toBe(array_sum($full['parts']))
        ->and($full['window_tokens'])->toBe(128000);
});

it('keeps a settled turn settled when something listening for its end fails', function (): void {
    Event::listen(TurnFinished::class, fn (): never => throw new RuntimeException('The listener broke.'));
    RuntimeAgent::fake(['Hi there.']);

    $turn = resolve(TurnLoop::class)->send($this->session, 'hello');

    expect($turn->status)->toBe(TurnStatus::Completed)
        ->and($turn->replyMessage->content)->toBe('Hi there.');
});

it('marks a reply cut off by the step limit, and lets the person carry on', function (): void {
    config()->set('runtime.max_steps', 1);
    RuntimeAgent::fake([new ToolCall('call_1', 'echo', ['text' => 'hi']), 'All done.']);

    $cutOff = resolve(TurnLoop::class)->send($this->session, 'Say hi, then sum it up');
    $finished = resolve(TurnLoop::class)->send($this->session, 'Continue where you left off.');

    expect($cutOff->status)->toBe(TurnStatus::Completed)
        ->and($cutOff->replyMessage->reachedStepLimit())->toBeTrue()
        ->and($finished->replyMessage->content)->toBe('All done.');
    $this->getJson("{$this->base}/sessions/{$this->session->id}")->assertOk()
        ->assertJsonPath('data.session.messages.1.step_limit', true)
        ->assertJsonPath('data.session.messages.3.step_limit', false);
});
