<?php

declare(strict_types=1);

use App\Actions\Workspaces\AcceptInvitation;
use App\Actions\Workspaces\InviteMember;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Notifications\Workspaces\InvitedToWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(fn () => Notification::fake());

/** Invite an email as the workspace owner and get the token from the emailed link. */
function inviteAndGetToken(Workspace $workspace, string $email, string $role = 'editor'): string
{
    Passport::actingAs($workspace->owner);
    test()->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => $email, 'role' => $role])->assertCreated();

    $token = '';

    Notification::assertSentOnDemand(InvitedToWorkspace::class, function (InvitedToWorkspace $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$token): bool {
        parse_str((string) parse_url($notification->acceptUrl, PHP_URL_QUERY), $query);
        $token = is_string($query['token'] ?? null) ? $query['token'] : '';

        return $notifiable->routes['mail'] === $email;
    });

    resolve('auth')->forgetGuards();

    return $token;
}

it('invites by email and lets the invited person join with the role', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));

    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('data.workspace.role', 'editor');

    expect($workspace->roleOf($ada))->toBe(Role::Editor);
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertUnprocessable();
});

it('sends the inviter\'s note with the invitation', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'ada@example.com', 'role' => 'editor', 'personal_note' => 'Jump in when you have a minute.'])->assertCreated();

    Notification::assertSentOnDemand(InvitedToWorkspace::class, fn (InvitedToWorkspace $notification): bool => $notification->note === 'Jump in when you have a minute.');
});

it('stores only a hash of the invitation token', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');

    expect(WorkspaceInvitation::query()->sole()->token_hash)->toBe(hash('sha256', $token))->not->toBe($token);
});

it('refuses an invitation meant for someone else or past its date', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');

    Passport::actingAs(User::factory()->create(['email' => 'eve@example.com']));
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertJsonValidationErrors('email');

    $this->travel(8)->days();
    Passport::actingAs(User::factory()->create(['email' => 'ada@example.com']));
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])
        ->assertJsonPath('errors.token.0', 'This invitation has expired.');
});

it('refuses to invite someone as owner or who is already a member', function (): void {
    $member = User::factory()->create(['email' => 'ada@example.com']);
    $workspace = Workspace::factory()->withMember($member, Role::Viewer)->create();
    Passport::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'new@example.com', 'role' => 'owner'])->assertJsonValidationErrors('role');
    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'Ada@Example.com', 'role' => 'admin'])->assertJsonValidationErrors('email');
});

it('lets only admins invite, change roles and remove members', function (): void {
    $editor = User::factory()->create();
    $viewer = User::factory()->create();
    $workspace = Workspace::factory()->withMember($editor, Role::Editor)->withMember($viewer, Role::Viewer)->create();
    Passport::actingAs($editor);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'x@example.com', 'role' => 'viewer'])->assertForbidden();
    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}", ['role' => 'admin'])->assertForbidden();
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}")->assertForbidden();
    $this->getJson("/api/v1/workspaces/{$workspace->id}/members")->assertOk()->assertJsonCount(3, 'data.members');
});

it('changes roles and removes members, never the owner', function (): void {
    $viewer = User::factory()->create();
    $workspace = Workspace::factory()->withMember($viewer, Role::Viewer)->create();
    Passport::actingAs($workspace->owner);

    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}", ['role' => 'admin'])->assertNoContent();
    expect($workspace->roleOf($viewer))->toBe(Role::Admin);

    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$workspace->owner_id}", ['role' => 'viewer'])->assertForbidden();
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$workspace->owner_id}")->assertForbidden();

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$viewer->id}")->assertNoContent();
    expect($workspace->members()->where('user_id', $viewer->id)->exists())->toBeFalse();
});

it('lets members leave but not the owner', function (): void {
    $member = User::factory()->create();
    $workspace = Workspace::factory()->withMember($member, Role::Member)->create();

    Passport::actingAs($member);
    $this->postJson("/api/v1/workspaces/{$workspace->id}/leave")->assertNoContent();

    resolve('auth')->forgetGuards();
    Passport::actingAs($workspace->owner);
    $this->postJson("/api/v1/workspaces/{$workspace->id}/leave")
        ->assertForbidden()
        ->assertJsonPath('message', 'Transfer ownership before leaving this workspace.');
});

it("can't withdraw another workspace's invitation", function (): void {
    $workspace = Workspace::factory()->create();
    $other = Workspace::factory()->create();
    inviteAndGetToken($other, 'ada@example.com');
    Passport::actingAs($workspace->owner);

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/".WorkspaceInvitation::query()->sole()->id)->assertNotFound();
});

it('refuses an invitation once its workspace is deleted, and deletes the invitation with it', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    Passport::actingAs($workspace->owner);
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertSuccessful();

    expect(WorkspaceInvitation::query()->count())->toBe(0);
    Passport::actingAs(User::factory()->create(['email' => 'ada@example.com']));
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertJsonPath('errors.token.0', 'This invitation is not valid.');
});

it('refuses an invitation when the workspace has no seat left for it', function (): void {
    syncSetup('plans');
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    $workspace->members()->create(['user_id' => User::factory()->create()->id, 'role' => Role::Member, 'joined_at' => now()]);
    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));

    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertClientError();

    expect($workspace->roleOf($ada))->toBeNull();
});

it('refuses to delete a workspace whose subscription would keep renewing, until its end is scheduled', function (SubscriptionStatus $status): void {
    $workspace = Workspace::factory()->create();
    $subscription = Subscription::factory()->for($workspace)->create(['status' => $status, 'ends_at' => null]);
    Passport::actingAs($workspace->owner);

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertStatus(409)->assertJsonPath('errors.code', 'active_subscription');
    expect($workspace->fresh())->not->toBeNull()
        ->and($workspace->members()->count())->toBe(1);

    $subscription->update(['ends_at' => now()->addWeek()]);
    $this->deleteJson("/api/v1/workspaces/{$workspace->id}")->assertSuccessful();
})->with([SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue]);

it('reuses a pending invitation for the same email, so a resend keeps one reservation and voids the older link', function (): void {
    $workspace = Workspace::factory()->create();
    $older = inviteAndGetToken($workspace, 'ada@example.com');
    $newest = inviteAndGetToken($workspace, 'ada@example.com');

    expect(WorkspaceInvitation::query()->count())->toBe(1);

    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $older])->assertJsonPath('errors.token.0', 'This invitation is not valid.');
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $newest])->assertSuccessful();

    expect($workspace->members()->where('user_id', $ada->id)->count())->toBe(1)
        ->and(WorkspaceInvitation::query()->pending()->count())->toBe(0);
});

/** Run a change once, just before the next transaction begins, as a concurrent request would. */
function beforeNextTransaction(Closure $change): void
{
    $ran = false;

    DB::connection()->beforeStartingTransaction(function () use ($change, &$ran): void {
        if (! $ran) {
            $ran = true;
            $change();
        }
    });
}

it('does not let an invitation revoked while it is being accepted add a member', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    $ada = User::factory()->create(['email' => 'ada@example.com']);
    beforeNextTransaction(fn () => WorkspaceInvitation::query()->delete());

    expect(fn () => resolve(AcceptInvitation::class)->handle($ada, $token))->toThrow(ValidationException::class, 'This invitation is not valid.');
    expect($workspace->members()->where('user_id', $ada->id)->exists())->toBeFalse();
});

it('does not invite someone who joins while the invitation is being sent', function (): void {
    $workspace = Workspace::factory()->create();
    $ada = User::factory()->create(['email' => 'ada@example.com']);
    beforeNextTransaction(fn () => $workspace->members()->create(['user_id' => $ada->id, 'role' => Role::Member, 'joined_at' => now()]));

    expect(fn () => resolve(InviteMember::class)->handle($workspace, $ada->email, Role::Viewer, $workspace->owner))
        ->toThrow(ValidationException::class, 'already a member');
    expect(WorkspaceInvitation::query()->count())->toBe(0);
});

it("can't revoke an invitation that has already been accepted", function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    Passport::actingAs(User::factory()->create(['email' => 'ada@example.com']));
    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertSuccessful();

    resolve('auth')->forgetGuards();
    Passport::actingAs($workspace->owner);
    $invitation = WorkspaceInvitation::query()->sole();

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}")->assertJsonValidationErrors('invitation');
    expect($invitation->fresh())->not->toBeNull();
});

it('forgets a role cached again before the removal committed', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->withMember($user, Role::Admin)->create();
    $member = $workspace->members()->where('user_id', $user->id)->sole();

    DB::transaction(function () use ($member, $workspace, $user): void {
        $member->delete();
        Cache::put("workspaces:{$workspace->id}:roles:{$user->id}", Role::Admin->value, 300);
    });

    expect($workspace->fresh()?->roleOf($user))->toBeNull();
});

it('does not let anyone join a suspended workspace', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    $workspace->forceFill(['suspended_at' => now()])->save();
    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));

    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertForbidden();

    expect($workspace->members()->where('user_id', $ada->id)->exists())->toBeFalse();
});

/** Have an admin invite someone, and get the workspace and admin. */
function invitationFromAdmin(): array
{
    $admin = User::factory()->create();
    $workspace = Workspace::factory()->withMember($admin, Role::Admin)->create();
    resolve(InviteMember::class)->handle($workspace, 'ada@example.com', Role::Admin, $admin);

    return [$workspace, $admin];
}

it('revokes the invitations of an admin who is removed, leaves or is demoted', function (string $method, string $path, array $data, bool $asAdmin): void {
    [$workspace, $admin] = invitationFromAdmin();
    Passport::actingAs($asAdmin ? $admin : $workspace->owner);

    $this->json($method, "/api/v1/workspaces/{$workspace->id}/".str_replace('{admin}', $admin->id, $path), $data)->assertNoContent();

    expect(WorkspaceInvitation::query()->count())->toBe(0)
        ->and($workspace->auditLogs()->where('action', 'invitation.revoked')->count())->toBe(1);
})->with([
    'removed' => ['DELETE', 'members/{admin}', [], false],
    'left' => ['POST', 'leave', [], true],
    'demoted' => ['PATCH', 'members/{admin}', ['role' => 'editor'], false],
]);

it('keeps the invitations of a member who may still invite', function (): void {
    [$workspace, $admin] = invitationFromAdmin();

    $workspace->members()->where('user_id', $admin->id)->sole()->update(['role' => Role::Admin, 'joined_at' => now()->subDay()]);

    expect(WorkspaceInvitation::query()->count())->toBe(1);
});

it('refuses an invitation whose sender may no longer invite', function (): void {
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');
    WorkspaceInvitation::query()->update(['invited_by' => User::factory()->create()->id]);
    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));

    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertJsonPath('errors.token.0', 'This invitation is not valid.');

    expect($workspace->members()->where('user_id', $ada->id)->exists())->toBeFalse();
});

it('gives a free seat to the next person after a downgrade, however many invitations are pending', function (): void {
    syncSetup('plans');
    $workspace = Workspace::factory()->create();
    $token = inviteAndGetToken($workspace, 'ada@example.com');

    foreach (['bo@example.com', 'cy@example.com'] as $email) {
        WorkspaceInvitation::query()->create(['workspace_id' => $workspace->id, 'email' => $email, 'role' => Role::Member, 'token_hash' => hash('sha256', $email), 'invited_by' => $workspace->owner_id, 'expires_at' => now()->addDay()]);
    }

    Passport::actingAs($ada = User::factory()->create(['email' => 'ada@example.com']));

    $this->postJson('/api/v1/workspaces/invitations/accept', ['token' => $token])->assertSuccessful();

    expect($workspace->roleOf($ada))->toBe(Role::Editor);
});
