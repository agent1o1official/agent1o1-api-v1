<?php

declare(strict_types=1);

namespace App\Actions\Approvals;

use App\Enums\Approvals\ApprovalStatus;
use App\Events\Approvals\ApprovalResolved;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use Illuminate\Database\Eloquent\Builder;

/** Decide an approval. */
final readonly class ResolveApproval
{
    /**
     * Approve or reject it once; two people deciding at the same moment get one winner, and a repeat of the same decision is a no-op.
     *
     * @param  array<string, mixed>  $inputs  the answers to its form, already checked
     * @param  array<string, mixed>  $edits  the arguments changed before approving an action
     *
     * @throws ApprovalClosed
     */
    public function handle(Approval $approval, bool $approved, ?User $decidedBy = null, ?string $note = null, array $inputs = [], string $channel = 'web', array $edits = [], bool $remember = false, bool $stop = false): Approval
    {
        $status = $approved ? ApprovalStatus::Approved : ApprovalStatus::Rejected;

        $claimed = Approval::query()
            ->whereKey($approval->id)
            ->where('status', ApprovalStatus::Pending)
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->update([
                'status' => $status,
                'decided_by' => $decidedBy?->id,
                'decided_at' => now(),
                'decision_note' => $note === null || trim($note) === '' ? null : $note,
                'decision_inputs' => $approved && $inputs !== [] ? json_encode($inputs) : null,
                'decision_channel' => $channel,
                'edited_arguments' => $approved && $edits !== [] ? json_encode($edits) : null,
                'remember_decision' => $approved && $remember,
                'stop_requested' => ! $approved && $stop,
                'updated_at' => now(),
            ]);

        $approval->refresh();

        if ($claimed === 0) {
            if ($approval->status === $status) {
                return $approval;
            }

            throw new ApprovalClosed($approval->status === ApprovalStatus::Pending ? ApprovalStatus::Expired : $approval->status);
        }

        event(new ApprovalResolved($approval));

        return $approval;
    }
}
