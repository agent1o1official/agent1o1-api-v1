<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Billing\CreditTransaction;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Charge a workspace for something that used credits, such as a run.
 *
 * Charging the same thing twice returns the first charge. What no grant can
 * pay for runs into overage when the workspace has it on, billed later, and
 * otherwise is charged as debt: the work already happened. A workspace
 * with no plan limit is only counted, not charged.
 */
final readonly class DeductCredits
{
    public function __construct(
        private CreditWallet $wallet,
        private UsagePeriods $usagePeriods,
        private CreditOverage $overage,
        private NotifyCreditUsage $notifyCreditUsage,
    ) {}

    /** Spend the credits from the workspace's grants and record the charge. */
    public function handle(Workspace $workspace, int $credits, Model $chargedFor, ?string $reason = null): CreditTransaction
    {
        [$transaction, $period] = DB::transaction(function () use ($workspace, $credits, $chargedFor, $reason): array {
            $locked = Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            // Read under the lock, so a billing cycle that just closed the period isn't charged.
            $period = UsagePeriod::query()->whereKey($this->usagePeriods->current($locked)->id)->lockForUpdate()->firstOrFail();

            $existing = CreditTransaction::query()
                ->where('source_type', $chargedFor->getMorphClass())
                ->where('source_id', $chargedFor->getKey())
                ->first();

            if ($existing !== null) {
                return [$existing, $period];
            }

            $spend = $period->credits_limit === null ? null : $this->wallet->spend($locked, $credits);

            $shortfall = $spend->shortfall ?? 0;
            $overageLeft = $this->overage->remainingFor($locked, $period);
            $overage = $overageLeft === null ? $shortfall : min($shortfall, $overageLeft);
            $debt = $shortfall - $overage;

            if ($overage > 0) {
                $period->increment('overage_credits_used', $overage);
            }

            if ($debt > 0) {
                $locked->increment('credit_debt', $debt);
            }

            $transaction = CreditTransaction::query()->create([
                'workspace_id' => $locked->id,
                'usage_period_id' => $period->id,
                'source_type' => $chargedFor->getMorphClass(),
                'source_id' => $chargedFor->getKey(),
                'credits' => $credits,
                'overage_credits' => $overage,
                'debt_credits' => $debt,
                'reason' => $reason,
            ]);

            foreach ($spend->allocations ?? [] as $allocation) {
                $transaction->allocations()->create(['credit_grant_id' => $allocation['grant']->id, 'credits' => $allocation['credits']]);
            }

            $period->increment('credits_used', $credits);
            $workspace->credit_debt = $locked->credit_debt;

            return [$transaction, $period];
        });

        $this->notifyCreditUsage->handle($workspace, $period->refresh());

        return $transaction;
    }
}
