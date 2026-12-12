<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\User;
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
     * Add the user with the invited role; the invitation must be theirs, unused and unexpired.
     *
     * @throws ValidationException
     */
    public function handle(User $user, string $token): WorkspaceMember
    {
        $invitation = WorkspaceInvitation::query()->where('token_hash', WorkspaceInvitation::hashToken($token))->first();

        match (true) {
            $invitation === null => throw ValidationException::withMessages(['token' => 'This invitation is not valid.']),
            $invitation->isAccepted() => throw ValidationException::withMessages(['token' => 'This invitation has already been accepted.']),
            $invitation->isExpired() => throw ValidationException::withMessages(['token' => 'This invitation has expired.']),
            $invitation->email !== $user->email => throw ValidationException::withMessages(['email' => 'This invitation was sent to a different email address.']),
            $invitation->workspace->members()->where('user_id', $user->id)->exists() => throw ValidationException::withMessages(['token' => 'You are already a member of this workspace.']),
            default => null,
        };

        $member = DB::transaction(function () use ($invitation, $user): WorkspaceMember {
            $invitation->update(['accepted_at' => now()]);

            $member = $invitation->workspace->members()->create([
                'user_id' => $user->id,
                'role' => $invitation->role,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
            ]);

            $this->recordAuditEvent->handle($invitation->workspace, AuditAction::MemberAdded, $member, ['email' => $user->email, 'role' => $invitation->role->value]);

            return $member;
        });

        $this->sendNotification->handle($invitation->workspace->ownersAndAdmins($user), new MemberJoined($invitation->workspace, $user->name, $invitation->role->value));

        return $member;
    }
}
