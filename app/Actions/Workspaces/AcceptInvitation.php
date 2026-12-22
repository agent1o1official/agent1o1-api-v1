<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\PlanLimit;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Models\Workspaces\WorkspaceMember;
use App\Notifications\Workspaces\MemberJoined;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Join a workspace from an invitation. */
final readonly class AcceptInvitation
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
        private SendNotification $sendNotification,
    ) {}

    /**
     * Add the user with the invited role; the invitation must be theirs, unused and unexpired, its sender still allowed to invite, and the workspace active with a seat for them.
     *
     * @throws ValidationException
     * @throws PlanLimitExceeded when the members already fill the plan's seats
     * @throws WorkspaceSuspended
     */
    public function handle(User $user, string $token): WorkspaceMember
    {
        $invitation = WorkspaceInvitation::query()->where('token_hash', WorkspaceInvitation::hashToken($token))->first();

        match (true) {
            $invitation === null, ! $invitation->workspace()->exists() => throw ValidationException::withMessages(['token' => 'This invitation is not valid.']),
            $invitation->isAccepted() => throw ValidationException::withMessages(['token' => 'This invitation has already been accepted.']),
            $invitation->isExpired() => throw ValidationException::withMessages(['token' => 'This invitation has expired.']),
            $invitation->email !== $user->email => throw ValidationException::withMessages(['email' => 'This invitation was sent to a different email address.']),
            $invitation->workspace->members()->where('user_id', $user->id)->exists() => throw ValidationException::withMessages(['token' => 'You are already a member of this workspace.']),
            default => null,
        };

        $member = DB::transaction(function () use ($invitation, $user): WorkspaceMember {
            // Read again under lock: the invitation may have been used, revoked or resent since the checks above.
            $workspace = Workspace::query()->whereKey($invitation->workspace_id)->lockForUpdate()->first();
            $current = WorkspaceInvitation::query()->whereKey($invitation->id)->lockForUpdate()->first();

            match (true) {
                $workspace === null, $current === null, $current->token_hash !== $invitation->token_hash => throw ValidationException::withMessages(['token' => 'This invitation is not valid.']),
                $current->isAccepted() => throw ValidationException::withMessages(['token' => 'This invitation has already been accepted.']),
                $workspace->members()->where('user_id', $user->id)->exists() => throw ValidationException::withMessages(['token' => 'You are already a member of this workspace.']),
                $workspace->isSuspended() => throw new WorkspaceSuspended,
                ! $this->mayStillInvite($workspace, $current->invited_by) => throw ValidationException::withMessages(['token' => 'This invitation is not valid.']),
                default => null,
            };

            $this->assertSeatFor($workspace);

            $current->update(['accepted_at' => now()]);

            $member = $workspace->members()->create([
                'user_id' => $user->id,
                'role' => $current->role,
                'invited_by' => $current->invited_by,
                'joined_at' => now(),
            ]);

            $this->recordAuditEvent->handle($workspace, AuditAction::MemberAdded, $member, ['email' => $user->email, 'role' => $current->role->value]);

            return $member;
        });

        $this->sendNotification->handle($invitation->workspace->ownersAndAdmins($user), new MemberJoined($invitation->workspace, $user->name, $member->role->value));

        return $member;
    }

    /** Determine whether the sender may still invite people to the workspace. */
    private function mayStillInvite(Workspace $workspace, string $inviterId): bool
    {
        return $workspace->owner_id === $inviterId
            || ($workspace->members()->where('user_id', $inviterId)->first()?->role->has(Permission::MemberInvite) ?? false);
    }

    /**
     * Stop when the members alone fill the plan; other pending invitations don't count against someone joining.
     *
     * @throws PlanLimitExceeded
     */
    private function assertSeatFor(Workspace $workspace): void
    {
        $max = $workspace->currentPlan()?->limit(PlanLimit::Members);

        if ($max !== null && $workspace->members()->count() >= $max) {
            throw new PlanLimitExceeded(PlanLimit::Members, $max);
        }
    }
}
