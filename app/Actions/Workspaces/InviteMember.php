<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\PlanLimit;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceInvitation;
use App\Notifications\Workspaces\InvitedToWorkspace;
use App\Notifications\Workspaces\MemberInvited;
use App\Services\Billing\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Invite someone to a workspace by email. */
final readonly class InviteMember
{
    public function __construct(
        private RecordAuditEvent $recordAuditEvent,
        private PlanLimits $planLimits,
        private SendNotification $sendNotification,
    ) {}

    /**
     * Save the invitation and email its link; only the token's hash is kept. The inviter's note goes in the email and isn't saved.
     *
     * @throws ValidationException
     * @throws PlanLimitExceeded
     */
    public function handle(Workspace $workspace, string $email, Role $role, User $inviter, ?string $note = null): WorkspaceInvitation
    {
        $email = User::normalizeEmail($email);

        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($workspace, $email, $role, $inviter, $token): WorkspaceInvitation {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            // Checked under the lock, so an invitation being accepted right now cannot slip past.
            if ($workspace->users()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'This person is already a member of the workspace.']);
            }

            $existing = $workspace->invitations()->pending()->where('email', $email)->latest()->first();

            if ($existing === null || $existing->isExpired()) {
                $this->planLimits->assertCanCreate($workspace, PlanLimit::Members);
            }

            $attributes = [
                'role' => $role,
                'token_hash' => WorkspaceInvitation::hashToken($token),
                'invited_by' => $inviter->id,
                'expires_at' => now()->addDays(7),
            ];

            if ($existing === null) {
                return $workspace->invitations()->create(['email' => $email, ...$attributes]);
            }

            $existing->update($attributes);

            return $existing;
        });

        $this->recordAuditEvent->handle($workspace, AuditAction::InvitationCreated, $invitation, ['email' => $email, 'role' => $role->value]);

        Notification::route('mail', $email)->notify(new InvitedToWorkspace(
            $workspace->name,
            $inviter->name,
            config()->string('app.frontend_url').'/invitations/accept?'.http_build_query(['token' => $token]),
            $note,
        ));

        $this->sendNotification->handle($workspace->ownersAndAdmins($inviter), new MemberInvited($workspace, $inviter->name, $email, $role->value));

        return $invitation;
    }
}
