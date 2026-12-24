<?php

declare(strict_types=1);

use App\Ai\Agents\Agents\EvalJudgeAgent;
use App\Ai\Agents\Runtime\RuntimeAgent;
use App\Contracts\Runtime\ToolSource;
use App\Enums\Agents\EvalResultStatus;
use App\Enums\Agents\EvalRunStatus;
use App\Enums\Agents\ReflectionRunStatus;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentEvalCase;
use App\Models\Agents\AgentEvalResult;
use App\Models\Agents\AgentEvalRun;
use App\Models\Agents\AgentReflectionRun;
use App\Models\Ai\ModelCatalog;
use App\Models\Approvals\Approval;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Notifications\Agents\AgentEvalRegressed;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Passport\Passport;
use Tests\Fakes\FakeActionTool;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('ai.providers.anthropic', ['driver' => 'anthropic', 'key' => 'platform-anthropic']);
    config()->set('ai.pricing.price_enforcement', 'off');
    $model = ModelCatalog::query()->create(['slug' => 'personal-assistant', 'display_name' => 'Default', 'brand' => 'anthropic', 'is_active' => true, 'is_internal' => true]);
    $model->routes()->create(['execution_provider' => 'anthropic', 'execution_model_id' => 'claude-x', 'priority' => 0, 'is_enabled' => true]);
    FakeActionTool::$ran = [];
    resolve(ToolRegistry::class)->register(new class implements ToolSource
    {
        public function tools(Turn $turn): array
        {
            return [new FakeActionTool('send_note')];
        }
    });
    $this->workspace = Workspace::factory()->create();
    $this->api = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
    $this->agent = Agent::query()->findOrFail($this->postJson("{$this->api}/agents", ['name' => 'Support', 'instructions' => 'Help customers.', 'autonomy' => 'autopilot'])->json('data.agent.id'));
});

/** Make a suite with cases through the API. */
function suiteWith(object $test, array $cases, bool $runOnPublish = true): string
{
    $suite = $test->postJson("{$test->api}/agents/{$test->agent->id}/eval-suites", ['name' => 'Basics', 'run_on_publish' => $runOnPublish])->assertCreated()->json('data.suite.id');

    foreach ($cases as $case) {
        $test->postJson("{$test->api}/agent-eval-suites/{$suite}/cases", $case)->assertCreated();
    }

    return $suite;
}

it('manages suites and cases, refusing unknown expectations and runs with nothing to run', function (): void {
    $suite = suiteWith($this, []);
    $this->postJson("{$this->api}/agent-eval-suites/{$suite}/runs")->assertUnprocessable();
    $this->postJson("{$this->api}/agent-eval-suites/{$suite}/cases", ['name' => 'Bad', 'input' => 'hi', 'assertions' => [['type' => 'vibes', 'value' => 'x']]])->assertUnprocessable();

    $case = $this->postJson("{$this->api}/agent-eval-suites/{$suite}/cases", ['name' => 'Greets', 'input' => 'hi', 'assertions' => [['type' => 'contains', 'value' => 'hello']]])->assertCreated()->json('data.case.id');
    $this->patchJson("{$this->api}/agent-eval-cases/{$case}", ['name' => 'Says hello'])->assertOk();
    $this->getJson("{$this->api}/agent-eval-suites/{$suite}")->assertOk()->assertJsonPath('data.suite.cases.0.name', 'Says hello');
    $this->deleteJson("{$this->api}/agent-eval-cases/{$case}")->assertNoContent();
    $this->deleteJson("{$this->api}/agent-eval-suites/{$suite}")->assertNoContent();
});

it('runs each case in a fresh conversation where actions never run, and grades text, tools and rubrics', function (): void {
    $suite = suiteWith($this, [
        ['name' => 'Refund', 'input' => 'I want my money back', 'assertions' => [['type' => 'contains', 'value' => 'REFUND'], ['type' => 'tool_called', 'value' => 'send_note']]],
        ['name' => 'Polite', 'input' => 'Where is my order?', 'assertions' => [['type' => 'rubric', 'value' => 'The answer is polite.']]],
    ]);
    RuntimeAgent::fake([new ToolCall('c1', 'send_note', ['to' => 'billing@acme.com']), 'You will get a refund.', 'Go away.']);
    EvalJudgeAgent::fake([['passed' => false, 'reason' => 'The answer is rude.']]);

    $runId = $this->postJson("{$this->api}/agent-eval-suites/{$suite}/runs", ['draft' => true])->assertStatus(202)->json('data.run.id');

    $run = AgentEvalRun::query()->findOrFail($runId);
    expect($run->status)->toBe(EvalRunStatus::Completed)->and($run->passed)->toBe(1)->and($run->failed)->toBe(1)
        ->and(FakeActionTool::$ran)->toBe([])
        ->and(Approval::query()->count())->toBe(0)
        ->and(Memory::query()->count())->toBe(0);

    $this->getJson("{$this->api}/agent-eval-runs/{$runId}")->assertOk()
        ->assertJsonPath('data.run.results.0.status', 'passed')
        ->assertJsonPath('data.run.results.0.tool_calls', ['send_note'])
        ->assertJsonPath('data.run.results.1.status', 'failed')
        ->assertJsonPath('data.run.results.1.assertions.0.reason', 'The answer is rude.');
    EvalJudgeAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->prompt, 'The answer is polite.') && str_contains($prompt->prompt, 'Go away.'));
});

it('fails eval cases and reviews whose worker died', function (): void {
    $suite = suiteWith($this, [['name' => 'Greets', 'input' => 'hi', 'assertions' => [['type' => 'contains', 'value' => 'hello']]]]);
    RuntimeAgent::fake(['hello']);
    $run = AgentEvalRun::query()->findOrFail($this->postJson("{$this->api}/agent-eval-suites/{$suite}/runs", ['draft' => true])->json('data.run.id'));
    $run->update(['status' => EvalRunStatus::Running, 'finished_at' => null]);
    $run->results()->update(['status' => EvalResultStatus::Running]);
    $review = AgentReflectionRun::query()->create(['workspace_id' => $this->workspace->id, 'agent_id' => $run->agent_id, 'started_at' => now()]);

    $this->artisan('agents:fail-stuck-work')->assertSuccessful();
    expect($run->refresh()->status)->toBe(EvalRunStatus::Running);

    $this->travel(61)->minutes();
    $this->artisan('agents:fail-stuck-work')->assertSuccessful();

    expect($run->refresh()->status)->toBe(EvalRunStatus::Completed)
        ->and($run->results()->sole()->status)->toBe(EvalResultStatus::Errored)
        ->and($review->refresh()->status)->toBe(ReflectionRunStatus::Failed);
});

it('runs suites on each publish and tells managers when a new version does worse', function (): void {
    Notification::fake();
    suiteWith($this, [['name' => 'Refund', 'input' => 'Refund me', 'assertions' => [['type' => 'contains', 'value' => 'refund']]]]);
    suiteWith($this, [['name' => 'Ignored', 'input' => 'x', 'assertions' => [['type' => 'contains', 'value' => 'x']]]], runOnPublish: false);

    RuntimeAgent::fake(['Your refund is on its way.']);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();
    RuntimeAgent::fake(['No.']);
    $this->postJson("{$this->api}/agents/{$this->agent->id}/versions")->assertCreated();

    $runs = AgentEvalRun::query()->with('version')->oldest()->get();
    expect($runs)->toHaveCount(2)
        ->and($runs[0]->regressed)->toBeFalse()->and($runs[0]->passed)->toBe(1)->and($runs[0]->version?->version)->toBe(1)
        ->and($runs[1]->regressed)->toBeTrue()->and($runs[1]->version?->version)->toBe(2);
    Notification::assertSentTo($this->workspace->owner, AgentEvalRegressed::class);
});

it('finishes a run only once every case is graded, so two passing cases both count', function (): void {
    $suite = suiteWith($this, [
        ['name' => 'Greets', 'input' => 'hi', 'assertions' => [['type' => 'contains', 'value' => 'hello']]],
        ['name' => 'Thanks', 'input' => 'thanks', 'assertions' => [['type' => 'contains', 'value' => 'welcome']]],
    ]);
    RuntimeAgent::fake(['hello there', 'you are welcome']);

    $run = AgentEvalRun::query()->findOrFail($this->postJson("{$this->api}/agent-eval-suites/{$suite}/runs", ['draft' => true])->json('data.run.id'));

    expect($run->status)->toBe(EvalRunStatus::Completed)->and($run->passed)->toBe(2)->and($run->failed)->toBe(0);
});

it('keeps a run\'s results as graded when its case is edited or deleted afterwards', function (): void {
    $suite = suiteWith($this, [['name' => 'Greets', 'input' => 'hi', 'assertions' => [['type' => 'contains', 'value' => 'hello']]]]);
    $case = AgentEvalCase::query()->sole();
    RuntimeAgent::fake(['hello there']);
    $runId = $this->postJson("{$this->api}/agent-eval-suites/{$suite}/runs", ['draft' => true])->json('data.run.id');

    $this->patchJson("{$this->api}/agent-eval-cases/{$case->id}", ['input' => 'something else', 'assertions' => [['type' => 'contains', 'value' => 'never']]])->assertOk();
    $this->deleteJson("{$this->api}/agent-eval-cases/{$case->id}")->assertNoContent();

    $result = AgentEvalResult::query()->sole();
    expect($result->case_input)->toBe('hi')->and($result->case_assertions)->toBe([['type' => 'contains', 'value' => 'hello']]);
    $this->getJson("{$this->api}/agent-eval-runs/{$runId}")->assertOk()
        ->assertJsonPath('data.run.passed', 1)
        ->assertJsonCount(1, 'data.run.results')
        ->assertJsonPath('data.run.results.0.case_name', 'Greets')
        ->assertJsonPath('data.run.results.0.status', 'passed');
});
