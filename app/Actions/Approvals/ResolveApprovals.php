<?php

declare(strict_types=1);

namespace App\Actions\Approvals;

use App\Data\Approvals\ApprovalDecision;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;

/**
 * Decide many approvals at once, each on its own, so one that can't be decided doesn't hold up the rest.
 */
final readonly class ResolveApprovals
{
    /** The most decisions one batch may hold. */
    public const int MAX = 100;

    /**
     * Create a new action instance.
     */
    public function __construct(private ResolveApproval $resolve) {}

    /**
     * Handle the decisions, getting each approval decided and a reason for each one skipped.
     *
     * @param  list<ApprovalDecision>  $decisions
     *
     * @return array{decided: list<Approval>, skipped: list<array{id: string, reason: string}>}
     */
    public function handle(string $workspaceId, User $user, array $decisions): array
    {
        $approvals = Approval::query()->with(['workspace', 'subject'])->where('workspace_id', $workspaceId)->whereKey(array_map(fn (ApprovalDecision $decision): string => $decision->approvalId, $decisions))->get()->keyBy('id');
        $decided = [];
        $skipped = [];

        foreach ($decisions as $decision) {
            $approval = $approvals->get($decision->approvalId);
            $reason = $this->blocker($approval, $decision, $user);

            if ($reason !== null || ! $approval instanceof Approval) {
                $skipped[] = ['id' => $decision->approvalId, 'reason' => $reason ?? 'Not found.'];

                continue;
            }

            try {
                $decided[] = $this->resolve->handle($approval, $decision->approved, $user, $decision->note, remember: $decision->remember, stop: $decision->stop);
            } catch (ApprovalClosed $exception) {
                $skipped[] = ['id' => $decision->approvalId, 'reason' => $exception->getMessage()];
            }
        }

        return ['decided' => $decided, 'skipped' => $skipped];
    }

    /**
     * Get why an approval can't be decided in a batch, or null when it can.
     */
    private function blocker(?Approval $approval, ApprovalDecision $decision, User $user): ?string
    {
        return match (true) {
            ! $approval instanceof Approval => 'Not found.',
            ! $approval->canBeDecidedBy($user) => 'You are not one of the people who can decide this.',
            $decision->approved && ($approval->form['fields'] ?? []) !== [] => 'This one asks questions, so it has to be approved on its own.',
            default => null,
        };
    }
}
