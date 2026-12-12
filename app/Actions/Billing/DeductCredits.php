<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Charge a workspace for something that used credits, such as a run.
 *
 * Charging the same thing twice returns the first charge. What no grant can
 * pay for is still charged, as debt: the work already happened. A workspace
 * with no plan limit is only counted, not charged.
 */
final readonly class DeductCredits
{
    public function __construct(
        private CreditWallet $wallet,
        private UsagePeriods $usagePeriods,
    ) {}

    /** Spend the credits from the workspace's grants and record the charge. */
    public function handle(Workspace $workspace, int $credits, Model $chargedFor, ?string $reason = null): CreditTransaction
    {
        $period = $this->usagePeriods->current($workspace);

        return DB::transaction(function () use ($workspace, $credits, $chargedFor, $reason, $period): CreditTransaction {
            $locked = Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            $existing = CreditTransaction::query()
                ->where('source_type', $chargedFor->getMorphClass())
                ->where('source_id', $chargedFor->getKey())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $spend = $period->credits_limit === null ? null : $this->wallet->spend($locked, $credits);

            $debt = $spend->shortfall ?? 0;

            if ($debt > 0) {
                $locked->increment('credit_debt', $debt);
            }

            $transaction = CreditTransaction::query()->create([
                'workspace_id' => $locked->id,
                'usage_period_id' => $period->id,
                'source_type' => $chargedFor->getMorphClass(),
                'source_id' => $chargedFor->getKey(),
                'credits' => $credits,
                'debt_credits' => $debt,
                'reason' => $reason,
            ]);

            foreach ($spend->allocations ?? [] as $allocation) {
                $transaction->allocations()->create(['credit_grant_id' => $allocation['grant']->id, 'credits' => $allocation['credits']]);
            }

            $period->increment('credits_used', $credits);
            $workspace->credit_debt = $locked->credit_debt;

            return $transaction;
        });
    }
}
