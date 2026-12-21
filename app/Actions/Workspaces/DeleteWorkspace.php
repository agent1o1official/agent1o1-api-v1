<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Workspaces\WorkspaceHasRenewingSubscription;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\DB;

/** Delete a workspace. */
final readonly class DeleteWorkspace
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Remove its members and pending invitations, and move anyone working in it out of it.
     *
     * @throws WorkspaceHasRenewingSubscription
     */
    public function handle(Workspace $workspace): void
    {
        DB::transaction(function () use ($workspace): void {
            if ($workspace->hasRenewingSubscription()) {
                throw new WorkspaceHasRenewingSubscription;
            }

            User::query()->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);

            $this->recordAuditEvent->handle($workspace, AuditAction::WorkspaceDeleted, $workspace, ['name' => $workspace->name]);

            $workspace->invitations()->delete();

            foreach ($workspace->members()->get() as $member) {
                $member->delete();
            }
            $workspace->delete();
        });
    }
}
