<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/**
 * Start a run of a published workflow that waits, then carries on.
 *
 * @param  array<string, mixed>  $wait
 */
function waitingRun(object $test, array $wait = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Wait', 'slug' => 'wait-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [
        ['key' => 'w', 'type' => 'wait', 'config' => $wait],
        ['key' => 'after', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'after']],
    ], 'edges' => [['from' => 'w', 'to' => 'after']]]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("/api/v1/workspaces/{$test->workspace->id}/workflows/{$workflow->id}/runs", ['input' => []])->assertStatus(202)->json('data.run.id'));
}

/** Get the waiting step of a run. */
function waitStep(Run $run): NodeRun
{
    return $run->nodeRuns()->where('key', 'w')->sole();
}

it('pauses on a one-time callback token, then carries on with what the callback sent', function (): void {
    $run = waitingRun($this);
    $step = waitStep($run);

    expect($step->status)->toBe(NodeRunStatus::AwaitingCallback)
        ->and($step->callback_token)->not->toBeNull();

    resolve(WorkflowRunner::class)->resolveCallback((string) $step->callback_token, ['approved' => true]);

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and(waitStep($run)->output)->toBe(['approved' => true])
        ->and(waitStep($run)->callback_token)->toBeNull();
});

it('carries on past a wait that runs out of time when set to, saying it timed out', function (): void {
    $run = waitingRun($this, ['timeout_seconds' => 1, 'continue_on_timeout' => true]);
    waitStep($run)->forceFill(['callback_expires_at' => now()->subMinute()])->save();

    $this->artisan('workflows:expire-waits')->assertSuccessful();

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and(waitStep($run)->output)->toBe(['timed_out' => true])
        ->and($run->nodeRuns()->where('key', 'after')->sole()->status)->toBe(NodeRunStatus::Completed);
});

it('ignores a timeout that lands after the callback already settled the wait', function (): void {
    $run = waitingRun($this, ['timeout_seconds' => 60]);
    $stale = waitStep($run);

    resolve(WorkflowRunner::class)->resolveCallback((string) $stale->callback_token, ['ok' => true]);
    resolve(WorkflowRunner::class)->expireWait($stale);

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and(waitStep($run)->status)->toBe(NodeRunStatus::Completed)
        ->and(waitStep($run)->output)->toBe(['ok' => true]);
});

it("refuses a callback that arrives after the wait's deadline", function (): void {
    $run = waitingRun($this, ['timeout_seconds' => 60]);
    $step = waitStep($run);
    $step->forceFill(['callback_expires_at' => now()->subSecond()])->save();

    expect(fn (): NodeRun => resolve(WorkflowRunner::class)->resolveCallback((string) $step->callback_token))->toThrow(ModelNotFoundException::class)
        ->and($step->refresh()->status)->toBe(NodeRunStatus::AwaitingCallback);
});
