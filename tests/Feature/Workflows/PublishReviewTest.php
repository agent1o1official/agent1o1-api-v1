<?php

declare(strict_types=1);

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Notifications\Workflows\PublishRequestDecided;
use App\Notifications\Workflows\PublishReviewRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    Plan::factory()->create(['slug' => 'free', 'is_active' => true, 'features' => ['workflow_approvals' => true]]);
    $this->workspace = Workspace::factory()->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
    $this->editor = reviewMember($this->workspace, Role::Editor);
    $this->workflow = Workflow::query()->create(['workspace_id' => $this->workspace->id, 'name' => 'Digest', 'slug' => 'digest']);
    Passport::actingAs($this->workspace->owner);
    $this->putJson("{$this->base}/workflows/{$this->workflow->id}/graph", ['nodes' => [['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => 'https://example.com/feed'], 'position' => ['x' => 0, 'y' => 0]]], 'edges' => []])->assertOk();
});

/** Add a member with a role. */
function reviewMember(Workspace $workspace, Role $role): User
{
    $user = User::factory()->create();
    $workspace->members()->create(['user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);

    return $user;
}

it('turns review on only while the plan includes it, and then refuses direct publishes', function (): void {
    $this->getJson("{$this->base}/publish-approval-policy")->assertOk()->assertJson(['data' => ['policy' => ['requires_approval' => false, 'plan_includes_approvals' => true, 'can_manage' => true, 'approver_count' => 1]]]);

    Passport::actingAs($this->editor);
    $this->putJson("{$this->base}/publish-approval-policy", ['require_publish_approval' => true])->assertForbidden();

    Passport::actingAs($this->workspace->owner);
    $this->putJson("{$this->base}/publish-approval-policy", ['require_publish_approval' => true])->assertOk()->assertJsonPath('data.policy.requires_approval', true);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/versions")->assertConflict();

    Plan::query()->update(['features' => []]);
    expect($this->workspace->fresh()->requiresPublishApproval())->toBeFalse();
    $this->putJson("{$this->base}/publish-approval-policy", ['require_publish_approval' => true])->assertStatus(403);
});

it('publishes exactly the reviewed copy when someone else approves it', function (): void {
    $this->workspace->forceFill(['require_publish_approval' => true])->save();

    Passport::actingAs($this->editor);
    $first = $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests", ['notes' => 'v1'])->assertCreated()->json('data.publish_request.id');
    $id = $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests", ['notes' => 'v1 again'])->assertCreated()->json('data.publish_request.id');
    Notification::assertSentToTimes($this->workspace->owner, PublishReviewRequested::class, 2);
    Notification::assertNotSentTo($this->editor, PublishReviewRequested::class);

    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/approve")->assertForbidden();
    $this->putJson("{$this->base}/workflows/{$this->workflow->id}/graph", ['nodes' => [], 'edges' => []])->assertOk();

    Passport::actingAs($this->workspace->owner);
    $this->getJson("{$this->base}/publish-requests")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.workflow.name', 'Digest');
    $this->getJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertOk()
        ->assertJsonPath('data.pending.id', $id)->assertJsonPath('data.pending.draft_changed_since', true)->assertJsonPath('data.pending.can_review', true)
        ->assertJsonPath('data.history.0.status', 'superseded');
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$first}/approve")->assertConflict();

    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/approve", ['notes' => 'ok'])->assertOk()
        ->assertJsonPath('data.publish_request.status', 'approved')->assertJsonPath('data.publish_request.published_version.version', 1);

    $workflow = $this->workflow->fresh();
    expect($workflow->currentVersion->graph['nodes'])->toHaveCount(1)
        ->and($workflow->currentVersion->published_by)->toBe($this->editor->id)
        ->and($workflow->has_unpublished_changes)->toBeTrue();
    Notification::assertSentTo($this->editor, PublishRequestDecided::class);
});

it('says in the workspace queue which live version each request would replace', function (): void {
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/versions")->assertCreated();
    $this->workspace->forceFill(['require_publish_approval' => true])->save();
    $this->putJson("{$this->base}/workflows/{$this->workflow->id}/graph", ['nodes' => [['key' => 'read', 'type' => 'rss_read', 'config' => ['url' => 'https://example.com/other'], 'position' => ['x' => 0, 'y' => 0]]], 'edges' => []])->assertOk();

    Passport::actingAs($this->editor);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertCreated();

    $this->getJson("{$this->base}/publish-requests")->assertOk()->assertJsonPath('data.0.base_version', ['id' => $this->workflow->fresh()->current_version_id, 'version' => 1]);
});

it('lets the requester withdraw and a reviewer reject, once', function (): void {
    $this->workspace->forceFill(['require_publish_approval' => true])->save();
    $admin = reviewMember($this->workspace, Role::Admin);

    Passport::actingAs($this->editor);
    $withdrawn = $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertCreated()->json('data.publish_request.id');
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$withdrawn}/withdraw")->assertOk()->assertJsonPath('data.publish_request.status', 'withdrawn');
    $id = $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertCreated()->json('data.publish_request.id');

    Passport::actingAs($admin);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/withdraw")->assertForbidden();
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/reject", ['notes' => 'not yet'])->assertOk()->assertJsonPath('data.publish_request.review_notes', 'not yet');
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/reject")->assertConflict();
    expect($this->workflow->fresh()->current_version_id)->toBeNull();
});

it('refuses a request when review is off or the draft is invalid', function (): void {
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertConflict();

    $this->workspace->forceFill(['require_publish_approval' => true])->save();
    $this->putJson("{$this->base}/workflows/{$this->workflow->id}/graph", ['nodes' => [['key' => 'x', 'type' => 'nope', 'config' => [], 'position' => ['x' => 0, 'y' => 0]]], 'edges' => []])->assertOk();
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertUnprocessable();
});

it('keeps a pin changed after review out of the approved version, and the draft open for another review', function (): void {
    $this->workspace->forceFill(['require_publish_approval' => true])->save();
    $node = $this->workflow->nodes()->sole();
    $pin = fn (string $value) => $this->postJson("{$this->base}/workflows/{$this->workflow->id}/nodes/{$node->id}/pin", ['data' => ['title' => $value]])->assertOk();

    $pin('A');
    Passport::actingAs($this->editor);
    $id = $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertCreated()->json('data.publish_request.id');

    Passport::actingAs($this->workspace->owner);
    $pin('B');
    $this->getJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertJsonPath('data.pending.draft_changed_since', true);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests/{$id}/approve")->assertOk();

    $workflow = $this->workflow->fresh();
    expect($workflow->currentVersion->graph['nodes'][0]['pinned_data'])->toBe(['title' => 'A'])
        ->and($workflow->has_unpublished_changes)->toBeTrue();

    Passport::actingAs($this->editor);
    $this->postJson("{$this->base}/workflows/{$this->workflow->id}/publish-requests")->assertCreated();
});
