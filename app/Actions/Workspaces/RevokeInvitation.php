<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\AuditAction;
use App\Models\Workspaces\WorkspaceInvitation;

/** Withdraw an invitation. */
final readonly class RevokeInvitation
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /** Delete it, so its link stops working. */
    public function handle(WorkspaceInvitation $invitation): void
    {
        $invitation->delete();

        $this->recordAuditEvent->handle($invitation->workspace, AuditAction::InvitationRevoked, $invitation, ['email' => $invitation->email]);
    }
}
