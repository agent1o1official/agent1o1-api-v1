<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\AuditAction;
use App\Models\Workspaces\WorkspaceInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Withdraw an invitation. */
final readonly class RevokeInvitation
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Delete it, so its link stops working.
     *
     * @throws ValidationException when the person has already joined
     */
    public function handle(WorkspaceInvitation $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $current = WorkspaceInvitation::query()->whereKey($invitation->id)->lockForUpdate()->first();

            if ($current?->isAccepted() === true) {
                throw ValidationException::withMessages(['invitation' => 'This invitation has already been accepted. Remove the member instead.']);
            }

            $invitation->delete();
        });

        $this->recordAuditEvent->handle($invitation->workspace, AuditAction::InvitationRevoked, $invitation, ['email' => $invitation->email]);
    }
}
