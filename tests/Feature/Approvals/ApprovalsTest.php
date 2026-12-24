<?php

declare(strict_types=1);

use App\Actions\Approvals\RequestApproval;
use App\Data\Approvals\NewApproval;
use App\Enums\Approvals\ApprovalRecommendation;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Role;
use App\Events\Approvals\ApprovalResolved;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Notifications\Approvals\ApprovalNeeded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    $this->workspace = Workspace::factory()->create();
    $this->run = Run::query()->create(['workspace_id' => $this->workspace->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Running, 'started_at' => now()]);
    $this->step = $this->run->nodeRuns()->create(['key' => 'approve', 'type' => 'human_approval', 'status' => NodeRunStatus::AwaitingApproval]);
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    Passport::actingAs($this->workspace->owner);
});

/** Ask for an approval of a workflow step. */
function askApproval(Workspace $workspace, array $overrides = []): Approval
{
    return resolve(RequestApproval::class)->handle(new NewApproval(...[
        'workspace' => $workspace,
        'source' => ApprovalSource::WorkflowStep,
        'title' => 'Send the invoice',
        ...$overrides,
    ]));
}

/** Add a member with a role. */
function memberWith(Workspace $workspace, Role $role): User
{
    $user = User::factory()->create();
    $workspace->members()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

    return $user;
}

it('asks once, tells the owners and admins, and takes a decision with checked answers', function (): void {
    Event::fake([ApprovalResolved::class]);
    $request = ['nodeRun' => $this->step, 'dedupeKey' => "node_run:{$this->step->id}", 'destination' => 'Gmail', 'recipients' => ['ana@example.com'], 'contentPreview' => 'Hi Ana', 'recommendation' => ApprovalRecommendation::Approve, 'safetyVerdict' => ['level' => 'safe', 'reasons' => []], 'form' => ['title' => 'Budget', 'fields' => [['key' => 'budget', 'type' => 'number', 'required' => true], ['key' => 'urgent', 'type' => 'boolean']]]];
    $approval = askApproval($this->workspace, $request);

    expect(askApproval($this->workspace, $request)->id)->toBe($approval->id)
        ->and($approval->run_id)->toBe($this->run->id)
        ->and($approval->form['fields'][0]['label'])->toBe('Budget');
    Notification::assertSentToTimes($this->workspace->owner, ApprovalNeeded::class, 1);

    $url = "{$this->base}/runs/{$this->run->id}/approvals/{$approval->id}/decide";

    $this->postJson($url, ['decision' => 'approve'])->assertUnprocessable()->assertJsonValidationErrors('inputs.budget');
    $this->getJson("{$this->base}/approvals")->assertOk()->assertJsonPath('data.0.id', $approval->id)->assertJsonPath('data.0.recipients', ['ana@example.com']);

    $this->postJson($url, ['decision' => 'approve', 'message' => 'Go', 'inputs' => ['budget' => '120', 'urgent' => 'yes']])
        ->assertOk()
        ->assertJsonPath('data.approval.decision', 'approved')
        ->assertJsonPath('data.approval.inputs', ['budget' => 120, 'urgent' => true])
        ->assertJsonPath('data.approval.message', 'Go');

    $this->postJson($url, ['decision' => 'approve', 'inputs' => ['budget' => 1]])->assertOk();
    $this->postJson($url, ['decision' => 'reject'])->assertStatus(409);

    Event::assertDispatchedTimes(ApprovalResolved::class, 1);
    $this->getJson("{$this->base}/dashboard/pending-approvals")->assertOk()->assertJsonCount(0, 'data');
});

it('lets only named approvers and the owner decide, and tells only them', function (): void {
    $approver = memberWith($this->workspace, Role::Member);
    $admin = memberWith($this->workspace, Role::Admin);
    $approval = askApproval($this->workspace, ['source' => ApprovalSource::AgentAction, 'approverIds' => [$approver->id]]);

    Notification::assertSentTo($approver, ApprovalNeeded::class);
    Notification::assertNotSentTo($admin, ApprovalNeeded::class);

    Passport::actingAs($admin);
    $this->postJson("{$this->base}/approvals/{$approval->id}/decision", ['decision' => 'reject'])->assertForbidden();

    Passport::actingAs($approver);
    $this->postJson("{$this->base}/approvals/{$approval->id}/decision", ['decision' => 'reject', 'message' => 'No'])->assertOk()->assertJsonPath('data.approval.status', 'rejected');

    $open = askApproval($this->workspace, ['source' => ApprovalSource::AgentAction]);
    Passport::actingAs(memberWith($this->workspace, Role::Viewer));
    $this->postJson("{$this->base}/approvals/{$open->id}/decision", ['decision' => 'approve'])->assertForbidden();
});

it('decides a batch only where the member may, skipping the rest and other workspaces', function (): void {
    $approver = memberWith($this->workspace, Role::Member);
    $theirs = askApproval($this->workspace, ['source' => ApprovalSource::AgentAction, 'approverIds' => [$approver->id]]);
    $notTheirs = askApproval($this->workspace, ['source' => ApprovalSource::AgentAction, 'approverIds' => [$this->workspace->owner_id]]);
    $elsewhere = askApproval(Workspace::factory()->create(), ['source' => ApprovalSource::AgentAction]);

    Passport::actingAs($approver);
    $this->postJson("{$this->base}/approvals/decisions", ['decisions' => [
        ['id' => $theirs->id, 'decision' => 'approve'],
        ['id' => $notTheirs->id, 'decision' => 'approve'],
        ['id' => $elsewhere->id, 'decision' => 'approve'],
    ]])->assertOk()
        ->assertJsonCount(1, 'data.approvals')
        ->assertJsonPath('data.skipped.0.id', $notTheirs->id)
        ->assertJsonPath('data.skipped.1', ['id' => $elsewhere->id, 'reason' => 'Not found.']);

    expect($theirs->refresh()->status)->toBe(ApprovalStatus::Approved)
        ->and($notTheirs->refresh()->status)->toBe(ApprovalStatus::Pending)
        ->and($elsewhere->refresh()->status)->toBe(ApprovalStatus::Pending);
});

it('expires approvals past their time and refuses a late decision', function (): void {
    $approval = askApproval($this->workspace, ['expiresAt' => now()->addHour()]);
    $later = askApproval($this->workspace, ['expiresAt' => now()->addDay()]);

    $this->travel(2)->hours();
    $this->postJson("{$this->base}/approvals/{$approval->id}/decision", ['decision' => 'approve'])->assertStatus(409);

    $this->artisan('approvals:expire')->assertSuccessful();

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Expired)
        ->and($later->refresh()->status)->toBe(ApprovalStatus::Pending);
    $this->getJson("{$this->base}/approvals?status=expired")->assertOk()->assertJsonCount(1, 'data');
});

it('withdraws the approvals of a cancelled run', function (): void {
    $approval = askApproval($this->workspace, ['nodeRun' => $this->step]);
    $other = askApproval($this->workspace);

    $this->postJson("{$this->base}/runs/{$this->run->id}/cancel")->assertOk();

    expect($approval->refresh()->status)->toBe(ApprovalStatus::Withdrawn)
        ->and($approval->decision_note)->toBe('The run was cancelled.')
        ->and($other->refresh()->status)->toBe(ApprovalStatus::Pending);
});

it('shows an Orb action only to the member it belongs to and the owner', function (): void {
    $member = memberWith($this->workspace, Role::Member);
    $approval = askApproval($this->workspace, ['source' => ApprovalSource::OrbAction, 'approverIds' => [$member->id]]);
    $url = "{$this->base}/approvals";

    Passport::actingAs(memberWith($this->workspace, Role::Admin));
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("{$url}/{$approval->id}")->assertNotFound();

    Passport::actingAs($member);
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $approval->id);

    Passport::actingAs($this->workspace->owner);
    $this->getJson("{$url}/{$approval->id}")->assertOk();
});

it('names the workflow each waiting step belongs to, and nothing for the other kinds', function (): void {
    $workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Refunds', 'slug' => 'refunds']);
    $this->run->update(['workflow_id' => $workflow->id]);
    $step = askApproval($this->workspace, ['nodeRun' => $this->step]);
    askApproval($this->workspace, ['source' => ApprovalSource::AgentAction]);

    $this->getJson("{$this->base}/approvals?source=workflow_step")->assertOk()
        ->assertJsonPath('data.0.workflow_id', $workflow->id)
        ->assertJsonPath('data.0.workflow_name', 'Refunds');
    $this->getJson("{$this->base}/approvals/{$step->id}")->assertOk()->assertJsonPath('data.approval.workflow_name', 'Refunds');
    $this->getJson("{$this->base}/approvals?source=agent_action")->assertOk()->assertJsonPath('data.0.workflow_name', null);
});
