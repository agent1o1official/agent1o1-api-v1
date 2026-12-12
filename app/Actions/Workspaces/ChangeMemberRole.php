<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\WorkspaceMember;
use App\Notifications\Workspaces\MemberRoleChanged;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/** Change a member's role. */
final readonly class ChangeMemberRole
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
        private SendNotification $sendNotification,
    ) {}

    /**
     * Give the member a new role; the owner's role never changes.
     *
     * @throws AuthorizationException
     */
    public function handle(WorkspaceMember $member, Role $role): void
    {
        if ($member->role === Role::Owner) {
            throw new AuthorizationException("The workspace owner's role cannot be changed.");
        }

        $previousRole = $member->role;

        $member->update(['role' => $role]);

        $this->recordAuditEvent->handle($member->workspace, AuditAction::MemberRoleChanged, $member, [
            'user_id' => $member->user_id,
            'from' => $previousRole->value,
            'to' => $role->value,
        ]);

        $actor = Auth::user();

        $this->sendNotification->handle(
            $member->workspace->ownersAndAdmins($actor instanceof User ? $actor : null),
            new MemberRoleChanged($member->workspace, $member->user->name ?? 'A member', $previousRole->value, $role->value),
        );
    }
}
