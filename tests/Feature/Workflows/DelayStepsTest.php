<?php

declare(strict_types=1);

use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

/**
 * Start a run of a published workflow that pauses for the seconds, then carries on.
 *
 * @param  list<string>  $breakpoints
 */
function delayedRun(object $test, int $seconds, array $breakpoints = []): Run
{
    $workflow = Workflow::query()->create(['workspace_id' => $test->workspace->id, 'name' => 'Delay', 'slug' => 'delay-'.Str::random(6)]);
    resolve(ReplaceWorkflowGraph::class)->handle($workflow, ['nodes' => [
        ['key' => 'd', 'type' => 'delay', 'config' => ['seconds' => $seconds]],
        ['key' => 'after', 'type' => 'string', 'config' => ['operation' => 'trim', 'text' => 'after']],
    ], 'edges' => [['from' => 'd', 'to' => 'after']]]);
    resolve(PublishWorkflow::class)->handle($workflow);

    return Run::query()->findOrFail($test->postJson("/api/v1/workspaces/{$test->workspace->id}/workflows/{$workflow->id}/runs", ['input' => [], 'breakpoints' => $breakpoints])->assertStatus(202)->json('data.run.id'));
}

it('reports the seconds it waited as its output and carries on', function (): void {
    $run = delayedRun($this, 30);

    expect($run->refresh()->status)->toBe(RunStatus::Completed)
        ->and($run->nodeRuns()->where('key', 'd')->sole()->status)->toBe(NodeRunStatus::Completed)
        ->and($run->nodeRuns()->where('key', 'd')->sole()->output)->toBe(['seconds' => 30]);
});

it('delays the job that moves the run on rather than holding a worker', function (): void {
    $run = delayedRun($this, 45, ['d']);
    Queue::fake([DispatchNextNodesJob::class]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/runs/{$run->id}/continue", ['mode' => 'continue'])->assertOk();

    Queue::assertPushed(DispatchNextNodesJob::class, fn (DispatchNextNodesJob $job): bool => $job->delay !== null);
});

it('caps a delay at seven days and never goes negative', function (): void {
    expect(runNode('delay', ['seconds' => 99999999], $this->workspace))->toBe(['seconds' => 604800])
        ->and(runNode('delay', ['seconds' => -5], $this->workspace))->toBe(['seconds' => 0])
        ->and(runNode('delay', [], $this->workspace))->toBe(['seconds' => 0]);
});
