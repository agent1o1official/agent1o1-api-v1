<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Events\Billing\CreditUsageCrossed;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\CreditsRunningLow;
use App\Notifications\Billing\OutOfCredits;
use App\Notifications\Billing\OverageCapReached;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\UpgradeSuggestion;
use Illuminate\Support\Facades\DB;

/** Email owners and admins as a period's allowance runs down, each threshold once. */
final readonly class NotifyCreditUsage
{
    public function __construct(
        private CreditWallet $wallet,
        private CreditOverage $overage,
        private SendNotification $sendNotification,
        private UpgradeSuggestion $upgrades,
    ) {}

    /** Send the alerts the period has newly earned. */
    public function handle(Workspace $workspace, UsagePeriod $period): void
    {
        if ($period->credits_limit === null || $period->credits_limit === 0) {
            return;
        }

        $percentUsed = (int) floor(min($period->credits_used, $period->credits_limit) * 100 / $period->credits_limit);
        $crossed = $this->claimThresholds($workspace, $period, $percentUsed);

        if ($crossed !== []) {
            event(new CreditUsageCrossed($workspace, max($crossed)));
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new CreditsRunningLow($workspace->id, $workspace->name, max($crossed), $this->upgrades->for($workspace)));
        }

        $outOfCredits = $this->wallet->balance($workspace) <= 0 && $this->overage->remainingFor($workspace, $period) === 0;

        if ($outOfCredits && $workspace->out_of_credits_notification_enabled && $this->claimOutOfCredits($period)) {
            $overageLimit = $this->overage->isEnabledFor($workspace) ? (int) $this->overage->effectiveLimitFor($workspace) : 0;

            $this->sendNotification->handle($workspace->ownersAndAdmins(), $overageLimit > 0 ? new OverageCapReached($workspace, $overageLimit) : new OutOfCredits($workspace->id, $workspace->name, $this->upgrades->for($workspace)));
        }
    }

    /**
     * Mark the thresholds newly crossed as told, with the period locked so charges side by side tell each once.
     *
     * @return list<int>
     */
    private function claimThresholds(Workspace $workspace, UsagePeriod $period, int $percentUsed): array
    {
        $reached = array_values(array_filter($workspace->creditUsageNotificationThresholds(), fn (int $threshold): bool => $threshold <= $percentUsed));

        if (array_diff($reached, $period->notified_thresholds ?? []) === []) {
            return [];
        }

        return DB::transaction(function () use ($period, $reached): array {
            $locked = UsagePeriod::query()->whereKey($period->id)->lockForUpdate()->firstOrFail();
            $notified = $locked->notified_thresholds ?? [];
            $crossed = array_values(array_diff($reached, $notified));

            if ($crossed !== []) {
                $locked->update(['notified_thresholds' => [...$notified, ...$crossed]]);
            }

            return $crossed;
        });
    }

    /** Claim the period's one out-of-credits alert; false when it was already sent. */
    private function claimOutOfCredits(UsagePeriod $period): bool
    {
        return $period->out_of_credits_notified_at === null
            && UsagePeriod::query()->whereKey($period->id)->whereNull('out_of_credits_notified_at')->update(['out_of_credits_notified_at' => now()]) === 1;
    }
}
