<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\WorkspaceMember;
use App\Notifications\Workspaces\MemberRemoved;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/** Take a member out of a workspace. */
final readonly class RemoveMember
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
        private SendNotification $sendNotification,
    ) {}

    /**
     * Remove the member, and move them out of the workspace if they were working in it; the owner can't be removed.
     *
     * @throws AuthorizationException
     */
    public function handle(WorkspaceMember $member): void
    {
        if ($member->role === Role::Owner) {
            throw new AuthorizationException('The workspace owner cannot be removed.');
        }

        User::query()
            ->whereKey($member->user_id)
            ->where('current_workspace_id', $member->workspace_id)
            ->update(['current_workspace_id' => null]);

        $member->delete();

        $this->recordAuditEvent->handle($member->workspace, AuditAction::MemberRemoved, $member, ['user_id' => $member->user_id]);

        $actor = Auth::user();

        $this->sendNotification->handle(
            $member->workspace->ownersAndAdmins($actor instanceof User ? $actor : null),
            new MemberRemoved($member->workspace, $member->user->name ?? 'A member'),
        );
    }
}
