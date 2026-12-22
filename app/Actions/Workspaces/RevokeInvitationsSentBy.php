<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\AuditAction;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;

/** Withdraw everything a member had invited people with, once they may no longer invite. */
final readonly class RevokeInvitationsSentBy
{
    /** Create a new action instance. */
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete the pending invitations the user sent in the workspace. */
    public function handle(string $workspaceId, string $userId): void
    {
        $sent = WorkspaceInvitation::query()->where('workspace_id', $workspaceId)->where('invited_by', $userId)->pending();

        if (! $sent->exists()) {
            return;
        }

        DB::transaction(function () use ($workspaceId, $sent): void {
            // The workspace is locked first, in the same order as accepting an invitation.
            Workspace::query()->whereKey($workspaceId)->lockForUpdate()->first();

            foreach ($sent->with('workspace')->lockForUpdate()->get() as $invitation) {
                $invitation->delete();

                $this->recordAuditEvent->handle($invitation->workspace, AuditAction::InvitationRevoked, $invitation, ['email' => $invitation->email]);
            }
        });
    }
}
