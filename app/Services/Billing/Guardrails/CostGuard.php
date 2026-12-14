<?php

declare(strict_types=1);

namespace App\Services\Billing\Guardrails;

use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\SpendKillSwitch;
use App\Exceptions\Billing\CostLimitReached;
use App\Models\Billing\CreditGrantAllocation;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Stop new AI work before it costs more than we allow.
 *
 * Checked, in order: the platform kill switch, a workspace throttle, the
 * plan's daily and weekly AI spend caps, the free tier's daily budget, and
 * the platform's daily budget (free and trial first, everyone at the hard
 * stop). Spend is credits at credit_value_usd unless the AI area reports
 * provider cost through measurePlatformSpendUsing.
 */
final class CostGuard
{
    /** @var ?Closure(CarbonInterface): float */
    private ?Closure $platformSpend = null;

    /**
     * Measure platform spend some other way, such as provider cost from AI calls.
     *
     * @param  Closure(CarbonInterface): float  $measure
     */
    public function measurePlatformSpendUsing(Closure $measure): void
    {
        $this->platformSpend = $measure;
    }

    /**
     * Stop here if the workspace may not start AI work now.
     *
     * @throws CostLimitReached
     */
    public function assertCanStart(Workspace $workspace): void
    {
        if (! config()->boolean('billing.guardrails.enabled')) {
            return;
        }

        $onFreeOrTrial = $this->onFreeOrTrial($workspace);
        $switch = SpendKillSwitch::tryFrom(config()->string('billing.guardrails.kill_switch', 'off')) ?? SpendKillSwitch::Off;

        if ($switch === SpendKillSwitch::Everyone || ($switch === SpendKillSwitch::FreeAndTrial && $onFreeOrTrial)) {
            throw new CostLimitReached('kill_switch', 'AI features are paused for a short time. Please try again later.');
        }

        $throttledUntil = Cache::get("spend-controls:throttle:{$workspace->id}");

        if (is_string($throttledUntil) && now()->lt($throttledUntil)) {
            throw new CostLimitReached('workspace_throttled', 'AI usage for this workspace is paused because of unusual activity. Contact support if this is unexpected.');
        }

        $plan = $workspace->currentPlan();

        $this->assertUnder($workspace, 'ai_cost_daily', $plan?->aiCostDailyUsd(), today(), 'today');
        $this->assertUnder($workspace, 'ai_cost_weekly', $plan?->aiCostWeeklyUsd(), now()->subDays(7), 'in the last 7 days');

        if ($onFreeOrTrial) {
            $this->assertFreeTierOpen();
        }

        $this->assertPlatformOpen($onFreeOrTrial);
    }

    /** Pause a workspace's AI usage until a time, for unusual activity. */
    public function throttle(Workspace $workspace, CarbonInterface $until): void
    {
        Cache::put("spend-controls:throttle:{$workspace->id}", $until->toIso8601String(), $until);
    }

    /** Let a paused workspace use AI again. */
    public function unthrottle(Workspace $workspace): void
    {
        Cache::forget("spend-controls:throttle:{$workspace->id}");
    }

    /** Get what a workspace's AI work cost since a time, in dollars. */
    public function spentSinceUsd(Workspace $workspace, CarbonInterface $since): float
    {
        return (int) CreditTransaction::query()->where('workspace_id', $workspace->id)->where('created_at', '>=', $since)->sum('credits') * $this->creditValueUsd();
    }

    /** Determine whether the workspace spends free or trial credits rather than paid ones. */
    private function onFreeOrTrial(Workspace $workspace): bool
    {
        $subscription = $workspace->activeSubscription();

        return (! $subscription instanceof Subscription && ! $workspace->activePlanGrant() instanceof PlanGrant) || $subscription?->onTrial() === true;
    }

    /**
     * Stop here if the workspace has spent its plan's cap in the window.
     *
     * @throws CostLimitReached
     */
    private function assertUnder(Workspace $workspace, string $limit, ?float $capUsd, CarbonInterface $since, string $window): void
    {
        if ($capUsd !== null && $this->spentSinceUsd($workspace, $since) >= $capUsd) {
            throw new CostLimitReached($limit, sprintf(
                "This workspace reached its plan's AI usage limit of $%.2f %s. It resets automatically, or upgrade your plan for a higher limit.",
                $capUsd,
                $window,
            ));
        }
    }

    /**
     * Stop free and trial work once free and trial credits cost the daily budget.
     *
     * @throws CostLimitReached
     */
    private function assertFreeTierOpen(): void
    {
        $budget = config('billing.guardrails.free_tier_daily_budget_usd');

        if (! is_numeric($budget) || $budget <= 0) {
            return;
        }

        $credits = (int) CreditGrantAllocation::query()
            ->whereHas('grant', fn (Builder $query): Builder => $query->whereIn('source', [CreditGrantSource::Free, CreditGrantSource::Trial]))
            ->where('created_at', '>=', today())
            ->sum('credits');

        if ($credits * $this->creditValueUsd() >= $budget) {
            Log::critical('Free and trial usage paused for today', ['spent_usd' => $credits * $this->creditValueUsd(), 'budget_usd' => $budget]);

            throw new CostLimitReached('free_tier_daily_budget', 'Free and trial usage is paused for today because of high demand. It resumes tomorrow, or choose a plan to continue now.');
        }
    }

    /**
     * Stop free and trial work at the platform's daily budget, and everyone at the hard stop.
     *
     * @throws CostLimitReached
     */
    private function assertPlatformOpen(bool $onFreeOrTrial): void
    {
        $budget = config('billing.guardrails.platform_daily_budget_usd');

        if (! is_numeric($budget) || $budget <= 0) {
            return;
        }

        $spent = (float) Cache::remember('spend-controls:platform-today:'.now()->toDateString(), 60, fn (): float => $this->platformSpendSince(today()));

        if ($spent >= $budget * max(1.0, config()->float('billing.guardrails.platform_hard_stop_ratio'))) {
            Log::critical('Platform AI spend hit its hard stop', ['spent_usd' => $spent, 'budget_usd' => $budget]);

            throw new CostLimitReached('platform_hard_stop', 'AI features are paused for today because of very high demand. They resume tomorrow.');
        }

        if ($onFreeOrTrial && $spent >= $budget) {
            Log::warning("Platform AI spend reached today's budget", ['spent_usd' => $spent, 'budget_usd' => $budget]);

            throw new CostLimitReached('platform_daily_budget', 'Free and trial usage is paused for today because of high demand. It resumes tomorrow, or choose a plan to continue now.');
        }
    }

    /** Get what all workspaces' AI work cost since a time, in dollars. */
    private function platformSpendSince(CarbonInterface $since): float
    {
        return $this->platformSpend instanceof Closure
            ? ($this->platformSpend)($since)
            : (int) CreditTransaction::query()->where('created_at', '>=', $since)->sum('credits') * $this->creditValueUsd();
    }

    /** Get what one credit costs us, in dollars. */
    private function creditValueUsd(): float
    {
        return config()->float('billing.credit_value_usd');
    }
}
