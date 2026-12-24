<?php

declare(strict_types=1);

namespace App\Actions\Approvals;

use App\Enums\Approvals\ApprovalStatus;
use App\Events\Approvals\ApprovalResolved;
use App\Models\Approvals\Approval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Close pending approvals nobody decided: past their expiry, or withdrawn because their work stopped. */
final readonly class CloseApprovals
{
    /**
     * Close each matching pending approval once, announcing it once any surrounding transaction commits, and count them.
     *
     * @param  Builder<Approval>  $query
     */
    public function handle(Builder $query, ApprovalStatus $status, ?string $note = null): int
    {
        $closed = 0;

        foreach ($query->pending()->lazyById(100) as $approval) {
            $claimed = Approval::query()->whereKey($approval->id)->where('status', ApprovalStatus::Pending)->update([
                'status' => $status,
                'decided_at' => now(),
                'decision_note' => $note,
                'updated_at' => now(),
            ]);

            if ($claimed === 1) {
                $closed++;
                DB::afterCommit(fn () => event(new ApprovalResolved($approval->refresh())));
            }
        }

        return $closed;
    }
}
