<?php

declare(strict_types=1);

use App\Actions\Approvals\RequestApproval;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Data\Approvals\NewApproval;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Billing\CreditTransaction;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Engine\LostJobRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Make and publish a workflow with the given steps and connections. */
function published(object $test, array $nodes, array $edges): Workflow
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Flow', 'slug' => 'flow-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => $nodes, 'edges' => $edges]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return $workflow->refresh();
}

/** A text step. */
function text(string $key, string $operation, string $text, array $options = []): array
{
    return ['key' => $key, 'type' => 'string', 'config' => ['operation' => $operation, 'text' => $text, ...($options === [] ? [] : ['_options' => $options])]];
}

/** A step that divides, failing on zero. */
function divide(string $key, string $b, array $options = []): array
{
    return ['key' => $key, 'type' => 'math', 'config' => ['operation' => 'divide', 'a' => '10', 'b' => $b, ...($options === [] ? [] : ['_options' => $options])]];
}

/** Start a run through the API and get it. */
function runOf(object $test, Workflow $workflow, array $body = []): Run
{
    return Run::query()->findOrFail($test->postJson("{$test->base}/workflows/{$workflow->id}/runs", $body)->assertStatus(202)->json('data.run.id'));
}

it('runs a published graph through its steps, taking the branch whose condition matches and charging each step once', function (): void {
    $workflow = published($this, [
        text('clean', 'trim', '  {{ input.name }} '),
        text('shout', 'uppercase', '{{ nodes.clean.result }}'),
        text('yes', 'lowercase', 'took {{ nodes.shout.result }}'),
        text('no', 'lowercase', 'never'),
        text('after_no', 'trim', 'never'),
    ], [
        ['from' => 'clean', 'to' => 'shout'],
        ['from' => 'shout', 'to' => 'yes', 'condition' => 'ANA'],
        ['from' => 'shout', 'to' => 'no', 'condition' => 'BOB'],
        ['from' => 'no', 'to' => 'after_no'],
    ]);

    $run = runOf($this, $workflow, ['input' => ['name' => 'ana']]);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->output['yes']['result'])->toBe('took ana')
        ->and($run->nodeRuns()->where('status', NodeRunStatus::Skipped)->pluck('key')->sort()->values()->all())->toBe(['after_no', 'no'])
        ->and(CreditTransaction::query()->where('source_type', 'node_run')->count())->toBe(3)
        ->and($run->workflow_version_id)->toBe($workflow->current_version_id);

    $draft = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Draft', 'slug' => 'draft']);
    $this->postJson("{$this->base}/workflows/{$draft->id}/runs")->assertUnprocessable();
});

it('retries a failing step, then follows its error connection or fails the run', function (): void {
    $routed = published($this, [divide('div', '0', ['max_attempts' => 2]), text('rescue', 'trim', 'saved {{ nodes.div.result }}')], [['from' => 'div', 'to' => 'rescue', 'condition' => 'error']]);
    $run = runOf($this, $routed);

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->nodeRuns()->where('key', 'div')->sole())->toMatchArray(['attempt' => 2, 'error' => "Can't divide by zero."])
        ->and($run->nodeRuns()->where('key', 'rescue')->sole()->status)->toBe(NodeRunStatus::Completed);

    $failing = published($this, [divide('div', '0'), text('after', 'trim', 'x')], [['from' => 'div', 'to' => 'after']]);
    $failed = runOf($this, $failing);

    expect($failed->status)->toBe(RunStatus::Failed)
        ->and($failed->error)->toBe("Can't divide by zero.")
        ->and($failed->nodeRuns()->where('key', 'after')->exists())->toBeFalse();

    $carried = published($this, [divide('div', '0', ['continue_on_error' => true]), text('after', 'trim', 'went on')], [['from' => 'div', 'to' => 'after']]);
    expect(runOf($this, $carried)->status)->toBe(RunStatus::Completed);

    $retry = $this->postJson("{$this->base}/runs/{$failed->id}/retry", ['from_node_key' => 'after'])->assertStatus(202)->json('data.run');
    expect($retry['retried_from_run_id'])->toBe($failed->id)
        ->and(Run::query()->findOrFail($retry['id'])->nodeRuns()->where('key', 'div')->sole()->status)->toBe(NodeRunStatus::Failed);

    $this->postJson("{$this->base}/runs/{$failed->id}/retry", ['from_node_key' => 'nope'])->assertUnprocessable();
});

it('stops a manual run at breakpoints with the settings it would use, then steps on', function (): void {
    $workflow = published($this, [text('a', 'trim', 'one'), text('b', 'uppercase', '{{ nodes.a.result }}'), text('c', 'lowercase', 'END')], [['from' => 'a', 'to' => 'b'], ['from' => 'b', 'to' => 'c']]);
    $run = runOf($this, $workflow, ['breakpoints' => ['b']]);
    $paused = $run->nodeRuns()->where('key', 'b')->sole();

    expect($run->status)->toBe(RunStatus::Running)
        ->and($paused->status)->toBe(NodeRunStatus::Paused)
        ->and($paused->output['config']['text'])->toBe('one');

    $this->postJson("{$this->base}/runs/{$run->id}/continue", ['mode' => 'step'])->assertOk();
    expect($run->nodeRuns()->where('key', 'c')->sole()->status)->toBe(NodeRunStatus::Paused);

    $this->postJson("{$this->base}/runs/{$run->id}/continue", ['mode' => 'continue'])->assertOk()->assertJsonPath('data.run.status', 'completed');
    $this->postJson("{$this->base}/runs/{$run->id}/continue", ['mode' => 'continue'])->assertStatus(409);
});

it('settles a waiting step from its one-time callback, or when its time runs out', function (): void {
    $workflow = published($this, [text('a', 'trim', 'x'), text('b', 'trim', '{{ nodes.a.reply }}')], [['from' => 'a', 'to' => 'b']]);
    $run = runOf($this, $workflow, ['breakpoints' => ['a']]);
    $step = $run->nodeRuns()->where('key', 'a')->sole();
    $token = Str::random(64);
    $step->forceFill(['status' => NodeRunStatus::AwaitingCallback, 'callback_token' => $token])->save();

    $this->postJson("/api/hooks/wait/{$token}", ['reply' => 'pong'])->assertOk();
    $this->postJson("/api/hooks/wait/{$token}", ['reply' => 'again'])->assertNotFound();

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->output['b']['result'])->toBe('pong');

    $timed = runOf($this, $workflow, ['breakpoints' => ['a']]);
    $timed->nodeRuns()->where('key', 'a')->sole()->forceFill(['status' => NodeRunStatus::AwaitingCallback, 'callback_token' => Str::random(64), 'callback_expires_at' => now()->subMinute()])->save();
    $this->artisan('workflows:expire-waits')->assertSuccessful();

    expect($timed->refresh()->status)->toBe(RunStatus::Failed)
        ->and($timed->error)->toBe('Wait timed out.');
});

it('fills in the template of a wait step\'s carry-on switch before its time runs out', function (bool $flag, RunStatus $status): void {
    $step = text('a', 'trim', 'x');
    $step['config']['continue_on_timeout'] = '{{ input.flag }}';
    $workflow = published($this, [$step], []);
    $run = runOf($this, $workflow, ['input' => ['flag' => $flag], 'breakpoints' => ['a']]);
    $run->nodeRuns()->where('key', 'a')->sole()->forceFill(['status' => NodeRunStatus::AwaitingCallback, 'callback_token' => Str::random(64), 'callback_expires_at' => now()->subMinute()])->save();

    $this->artisan('workflows:expire-waits')->assertSuccessful();

    expect($run->refresh()->status)->toBe($status);
})->with([[true, RunStatus::Completed], [false, RunStatus::Failed]]);

it('refuses to publish a per-step timeout nothing would honour', function (): void {
    try {
        published($this, [text('a', 'trim', 'x', ['timeout_seconds' => 30])], []);
        $this->fail('Publishing should have been refused.');
    } catch (WorkflowInvalid $exception) {
        expect(json_encode($exception->errors()))->toContain("Per-step timeouts aren't supported");
    }
});

it('carries on a step once its approval is given, and fails the run when it is rejected', function (): void {
    $workflow = published($this, [text('a', 'trim', 'x'), text('b', 'trim', 'approved by {{ nodes.a.message }}')], [['from' => 'a', 'to' => 'b']]);
    $ask = function () use ($workflow): array {
        $run = runOf($this, $workflow, ['breakpoints' => ['a']]);
        $step = $run->nodeRuns()->where('key', 'a')->sole();
        $step->forceFill(['status' => NodeRunStatus::AwaitingApproval])->save();
        $approval = resolve(RequestApproval::class)->handle(new NewApproval($this->workspace, ApprovalSource::WorkflowStep, 'Go?', nodeRun: $step));

        return [$run, $approval];
    };

    [$run, $approval] = $ask();
    $this->postJson("{$this->base}/runs/{$run->id}/approvals/{$approval->id}/decide", ['decision' => 'approve', 'message' => 'Ana'])->assertOk();

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->output['b']['result'])->toBe('approved by Ana');

    [$rejected, $second] = $ask();
    $this->postJson("{$this->base}/runs/{$rejected->id}/approvals/{$second->id}/decide", ['decision' => 'reject', 'message' => 'No'])->assertOk();

    expect($rejected->refresh()->status)->toBe(RunStatus::Failed)
        ->and($rejected->error)->toBe('Approval rejected. No');
});

it('recovers lost steps and fails stuck ones, charging only steps that ran', function (): void {
    $workflow = published($this, [text('a', 'trim', 'x'), text('b', 'trim', 'y')], [['from' => 'a', 'to' => 'b']]);
    $run = runOf($this, $workflow, ['breakpoints' => ['a']]);
    $step = $run->nodeRuns()->where('key', 'a')->sole();

    $step->forceFill(['status' => NodeRunStatus::Pending])->save();
    resolve(LostJobRecovery::class)->afterLostStep($step->id);
    expect($step->refresh()->status)->toBe(NodeRunStatus::Paused);

    $step->forceFill(['status' => NodeRunStatus::Running, 'started_at' => now()->subHour()])->save();
    $this->artisan('workflows:fail-stuck-steps')->assertSuccessful();

    expect($run->refresh()->status)->toBe(RunStatus::Failed)
        ->and($step->refresh()->error)->toBe('The step stopped before finishing: its worker was lost or timed out.');

    $cancelled = runOf($this, $workflow, ['breakpoints' => ['a']]);
    $this->postJson("{$this->base}/runs/{$cancelled->id}/cancel")->assertOk();

    expect(CreditTransaction::query()->where('source_id', $cancelled->nodeRuns()->sole()->id)->exists())->toBeFalse()
        ->and(NodeRun::query()->where('run_id', $cancelled->id)->sole()->status)->toBe(NodeRunStatus::Cancelled);
});
