<?php

declare(strict_types=1);

namespace App\Actions\Workspaces;

use App\Actions\Notifications\SendNotification;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Role;
use App\Jobs\Billing\MoveBillingEmailJob;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Workspaces\OwnershipTransferred;
use App\Services\Billing\Abuse\FreeCreditPolicy;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Hand a workspace to another of its members. */
final readonly class TransferOwnership
{
    /** Create a new action instance. */
    public function __construct(
        private FreeCreditPolicy $freeCredits,
        private RecordAuditEvent $recordAuditEvent,
        private SendNotification $sendNotification,
        private PaymentManager $payments,
    ) {}

    /**
     * Make the member the owner and keep the previous owner on as an admin; the plan, credits and payment details stay with the workspace.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(Workspace $workspace, User $owner, string $newOwnerId): Workspace
    {
        [$transferred, $newOwner] = DB::transaction(function () use ($workspace, $owner, $newOwnerId): array {
            // Joining, leaving and deleting wait on the same lock, so two transfers can't both win.
            $locked = Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            if ($locked->owner_id !== $owner->id) {
                throw new AuthorizationException('Only the owner can transfer this workspace.');
            }

            $member = $locked->members()->with('user')->where('user_id', $newOwnerId)->where('user_id', '!=', $owner->id)->lockForUpdate()->first();
            $newOwner = $member?->user;

            if ($member === null || $newOwner === null) {
                throw ValidationException::withMessages(['user_id' => 'Choose another member of this workspace.']);
            }

            if ($newOwner->isSuspended()) {
                throw ValidationException::withMessages(['user_id' => "This person's account is suspended, so they can't own a workspace."]);
            }

            // Settled first, so giving a workspace away never frees up another one's worth of free credits.
            $this->freeCredits->freeWorkspaceIdFor($owner);
            $this->freeCredits->freeWorkspaceIdFor($newOwner);

            $locked->update(['owner_id' => $newOwner->id]);
            $locked->transfers()->create(['previous_owner_id' => $owner->id]);
            $member->update(['role' => Role::Owner]);
            $locked->members()->where('user_id', $owner->id)->firstOrFail()->update(['role' => Role::Admin]);

            $this->recordAuditEvent->handle($locked, AuditAction::WorkspaceOwnershipTransferred, $member, [
                'user_id' => $newOwner->id,
                'previous_owner_id' => $owner->id,
            ]);

            return [$locked, $newOwner];
        });

        dispatch(new MoveBillingEmailJob($transferred->id, $owner->id));

        $renewing = $transferred->renewingSubscription();
        $gateway = $renewing instanceof Subscription ? $this->payments->driver($renewing->gateway)->capabilities() : null;

        // The previous owner hears too, in case it wasn't them.
        $this->sendNotification->handle($transferred->ownersAndAdmins(), new OwnershipTransferred($transferred, $newOwner->name, $owner->name, $gateway));

        return $transferred;
    }
}
