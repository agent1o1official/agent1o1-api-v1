<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Support\Facades\DB;

/** What a super admin can do to a workspace: lock it, so members are refused and nothing runs, restore it, and remove a member; each audited with its reason. */
final readonly class WorkspaceModeration
{
    public function __construct(private AdminAudit $audit, private RecordAuditEvent $recordAuditEvent) {}

    /** Suspend a workspace. */
    public function suspend(SuperAdmin $actor, Workspace $workspace, string $reason): Workspace
    {
        if ($workspace->isSuspended()) {
            return $workspace;
        }

        DB::transaction(function () use ($actor, $workspace, $reason): void {
            $workspace->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason])->save();
            $this->audit->record($actor, 'workspaces.suspended', $workspace, ['suspended' => false], ['suspended' => true], $reason);
        });

        return $workspace;
    }

    /** Restore a suspended workspace. */
    public function unsuspend(SuperAdmin $actor, Workspace $workspace, string $reason): Workspace
    {
        if (! $workspace->isSuspended()) {
            return $workspace;
        }

        DB::transaction(function () use ($actor, $workspace, $reason): void {
            $workspace->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
            $this->audit->record($actor, 'workspaces.unsuspended', $workspace, ['suspended' => true], ['suspended' => false], $reason);
        });

        return $workspace;
    }

    /**
     * Remove a member; never the owner, since moving ownership is the owner's own act.
     *
     * @throws AdminRefused
     */
    public function removeMember(SuperAdmin $actor, Workspace $workspace, WorkspaceMember $member, string $reason): void
    {
        if ($member->user_id === $workspace->owner_id) {
            throw new AdminRefused('The workspace owner cannot be removed.', 409);
        }

        DB::transaction(function () use ($actor, $workspace, $member, $reason): void {
            $this->audit->record($actor, 'workspaces.member_removed', $workspace, ['user_id' => $member->user_id, 'role' => $member->role->value], null, $reason);
            User::query()->whereKey($member->user_id)->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);
            $member->delete();
            $this->recordAuditEvent->handle($workspace, AuditAction::MemberRemoved, $member, ['user_id' => $member->user_id]);
        });
    }
}
