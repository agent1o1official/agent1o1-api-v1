<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Actions\Notifications\SendNotification;
use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\ReferralOnPlan;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralStatus;
use App\Enums\Billing\ReferralTrigger;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\ReferralMilestoneReached;
use App\Notifications\Billing\ReferralRewardGranted;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\Stripe\StripeBalance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The rewards ledger: what a step earns, held until it is due, then given once.
 *
 * Every reward has a key, so running anything twice never earns twice, and a
 * reward that depends on a payment is checked again before it is given.
 */
final readonly class ReferralRewards
{
    private const int DAYS_PER_MONTH = 30;

    public function __construct(
        private ReferralCodes $codes,
        private ReferralMilestones $milestones,
        private CreditWallet $wallet,
        private UsagePeriods $periods,
        private SendNotification $send,
        private StripeBalance $balance,
    ) {}

    /** Get the plan time rewards are giving a workspace now, the one that lasts longest. */
    public function planTimeFor(Workspace $workspace): ?PlanGrant
    {
        return PlanGrant::query()->active()->with('plan')->where('workspace_id', $workspace->id)->where('source', PlanGrantSource::Referral)->latest('expires_at')->first();
    }

    /** Earn what the programme gives for a step; one that can happen again names the occasion and its payment. */
    public function earn(Referral $referral, ReferralTrigger $trigger, ?string $occasion = null, ?ReferralPayment $payment = null): void
    {
        DB::transaction(function () use ($referral, $trigger, $occasion, $payment): void {
            // Locking the referrer's code makes their rewards be earned one at a time, so caps hold when steps arrive together.
            $code = ReferralCode::query()->where('user_id', $referral->referrer_id)->lockForUpdate()->first();

            $this->earnLocked($referral, $trigger, $occasion, $payment, $code?->multiplier() ?? 1.0);
        });
    }

    /** Earn each rule's reward for a step, with the referrer's rewards locked. */
    private function earnLocked(Referral $referral, ReferralTrigger $trigger, ?string $occasion, ?ReferralPayment $payment, float $multiplier): void
    {
        $joinedPlan = $this->codes->rewardWorkspace($referral->referred)?->currentPlan();
        $payments = match (true) {
            $payment instanceof ReferralPayment => [$payment],
            $trigger === ReferralTrigger::FirstPayment => $this->milestones->payments($referral->referred),
            default => null,
        };

        foreach ($referral->program->rules()->where('is_active', true)->where('trigger', $trigger)->orderBy('sort_order')->get() as $rule) {
            $recipient = $rule->recipient === ReferralRecipient::Referrer ? $referral->referrer : $referral->referred;

            if (! $rule->runsAt(now()) || ! $rule->allowsPlan($joinedPlan?->slug) || ($payments !== null && ! array_any($payments, $rule->allowsPayment(...)))) {
                continue;
            }

            if ($trigger === ReferralTrigger::Milestone && $this->convertedBy($referral->referrer) < ($rule->milestone ?? PHP_INT_MAX)) {
                continue;
            }

            if ($rule->max_per_person !== null && ReferralReward::query()->where('rule_id', $rule->id)->where('user_id', $recipient->id)->where('status', '!=', ReferralRewardStatus::Revoked)->count() >= $rule->max_per_person) {
                continue;
            }

            $scale = $rule->recipient === ReferralRecipient::Referrer ? $multiplier : 1.0;
            $credits = $rule->recipient === ReferralRecipient::Referrer ? $this->withinMonthlyCap($referral, $this->scaled($rule->credits, $scale), $recipient) : $rule->credits;

            $amount = $this->scaled($rule->amount_percent === null ? $rule->amount_cents : (int) round(($joinedPlan->price_monthly ?? 0) * $rule->amount_percent / 100), $scale);

            if (($rule->reward === ReferralRewardType::Credits && ($credits ?? 0) <= 0) || ($rule->reward === ReferralRewardType::InvoiceCredit && ($amount ?? 0) <= 0)) {
                continue;
            }

            $reward = ReferralReward::query()->createOrFirst(['idempotency_key' => $trigger === ReferralTrigger::Milestone ? "rule:{$rule->id}:user:{$recipient->id}" : "rule:{$rule->id}:referral:{$referral->id}".($occasion === null ? '' : ":{$occasion}")], [
                'referral_id' => $referral->id,
                'rule_id' => $rule->id,
                'user_id' => $recipient->id,
                'trigger' => $trigger,
                'reward' => $rule->reward,
                'credits' => $rule->reward === ReferralRewardType::PlanTime ? ($rule->fallback_credits ?? $credits) : $credits,
                'plan_id' => $rule->plan_id,
                'days' => $this->scaled($rule->days, $scale),
                'amount_cents' => $amount,
                'status' => $referral->program->manual_approval ? ReferralRewardStatus::AwaitingApproval : ReferralRewardStatus::Held,
                'grant_after' => now()->addDays($rule->hold_days ?? $referral->program->hold_days),
            ]);

            if ($trigger === ReferralTrigger::Milestone && $reward->wasRecentlyCreated) {
                $this->send->handle([$recipient], new ReferralMilestoneReached((int) $rule->milestone));
            }
        }
    }

    /** Give every held reward that is due, getting how many. */
    public function grantDue(): int
    {
        $granted = 0;

        foreach (ReferralReward::query()->with(['user', 'referral.referred', 'plan'])->where('status', ReferralRewardStatus::Held)->where('grant_after', '<=', now())->lazyById(100) as $reward) {
            $granted += $this->grant($reward) ? 1 : 0;
        }

        return $granted;
    }

    /** Give a reward now, into the workspace it names or else the one they get rewards in, unless its payment was taken back; it waits while they own no workspace, or are on as good a plan and have had their month's credits instead (unless its rule extends the plan anyway or skips it), or have never paid through Stripe when it is money off an invoice. */
    public function grant(ReferralReward $reward): bool
    {
        if ($reward->trigger->dependsOnPayment() && $reward->referral instanceof Referral && $this->milestones->wasRefunded($reward->referral)) {
            $this->revoke($reward, 'The payment was refunded.');

            return false;
        }

        $workspace = $reward->workspace_id !== null ? Workspace::query()->find($reward->workspace_id) : $this->codes->rewardWorkspace($reward->user);

        if (! $workspace instanceof Workspace) {
            return false;
        }

        try {
            $given = $this->give($reward, $workspace);
        } catch (PaymentGatewayFailed $exception) {
            report($exception);

            return false;
        }

        if ($given) {
            $reward->refresh();
            $this->send->handle([$reward->user], new ReferralRewardGranted($reward, $workspace->id));
        }

        return $given;
    }

    /**
     * Hand over what it is, once.
     *
     * @throws PaymentGatewayFailed
     */
    private function give(ReferralReward $reward, Workspace $workspace): bool
    {
        return DB::transaction(function () use ($reward, $workspace): bool {
            $locked = ReferralReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [ReferralRewardStatus::Granted, ReferralRewardStatus::Revoked], true)) {
                return false;
            }

            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            $plan = $locked->reward === ReferralRewardType::PlanTime ? $locked->plan : null;
            $current = $workspace->currentPlan();
            $ruleId = $locked->getAttribute('rule_id');
            $rule = $plan instanceof Plan && is_string($ruleId) ? ReferralRule::query()->whereKey($ruleId)->first() : null;
            $onPlan = $rule instanceof ReferralRule ? $rule->if_already_on_plan : ReferralOnPlan::Credits;
            $needsPlan = $plan instanceof Plan && (! $current instanceof Plan || ($current->tier ?? 0) < ($plan->tier ?? 0) || $this->runningGrant($workspace, $plan) instanceof PlanGrant);

            if ($plan instanceof Plan && ! $needsPlan && $onPlan === ReferralOnPlan::Skip) {
                $locked->fill(['status' => ReferralRewardStatus::Revoked, 'reason' => 'Already on as good a plan.'])->save();

                return false;
            }

            if ($plan instanceof Plan && ! $needsPlan && $rule instanceof ReferralRule && $onPlan !== ReferralOnPlan::Extend) {
                $this->swapPlanTime($locked, $workspace, $plan, $onPlan);
            }

            if ($locked->reward === ReferralRewardType::InvoiceCredit) {
                $locked->balance_transaction_id = $this->balance->add($workspace, (int) $locked->amount_cents, 'Referral reward', "referral-reward:{$locked->id}:give");

                if ($locked->balance_transaction_id === null) {
                    return false;
                }
            } elseif ($locked->reward === ReferralRewardType::TrialDays || $locked->balance_transaction_id !== null) {
                $locked->workspace_id = $workspace->id;
            } elseif ($plan instanceof Plan && ($needsPlan || $onPlan === ReferralOnPlan::Extend)) {
                $locked->days = $this->withinStackCap($locked, $workspace, $plan);

                if ($locked->days === 0) {
                    $locked->fill(['status' => ReferralRewardStatus::Revoked, 'revoked_at' => now(), 'reason' => 'Already has the most reward plan time a referrer can stack.'])->save();

                    return false;
                }

                $locked->plan_grant_id = $this->givePlanTime($workspace, $plan, $locked->days)->id;
            } elseif (($locked->credits ?? 0) > 0) {
                $locked->credit_grant_id = $this->wallet->grant($workspace, CreditGrantSource::Referral, (int) $locked->credits, ['idempotency_key' => "referral-reward:{$locked->id}", 'reference' => $locked, 'reason' => 'Referral reward'])->id;
            } else {
                return false;
            }

            $locked->fill(['status' => ReferralRewardStatus::Granted, 'granted_at' => now(), 'workspace_id' => $workspace->id])->save();

            return true;
        });
    }

    /**
     * Give what a plan's time is worth to someone already on as good a plan: money off their next invoice when the rule says so and they pay through Stripe, or else credits.
     *
     * @throws PaymentGatewayFailed
     */
    private function swapPlanTime(ReferralReward $reward, Workspace $workspace, Plan $plan, ReferralOnPlan $onPlan): void
    {
        $months = ($reward->days ?? 0) / self::DAYS_PER_MONTH;
        $cents = (int) round(($plan->price_monthly ?? 0) * $months);

        if ($onPlan === ReferralOnPlan::InvoiceCredit && $cents > 0 && ($workspace->activeSubscription()->gateway ?? PaymentGateway::Stripe) === PaymentGateway::Stripe) {
            $reward->balance_transaction_id = $this->balance->add($workspace, $cents, 'Referral reward', "referral-reward:{$reward->id}:give");

            if ($reward->balance_transaction_id !== null) {
                $reward->fill(['amount_cents' => $cents, 'credits' => null]);

                return;
            }
        }

        $credits = $reward->credits ?? (int) round(($plan->credits_monthly ?? 0) * $months);
        $referral = $reward->referral;
        $reward->credits = $referral instanceof Referral && $reward->user_id === $referral->referrer_id ? $this->withinMonthlyCap($referral, $credits, $reward->user) : $credits;
    }

    /** Get the extra trial days a workspace has earned, added to the plan's own when it starts its trial. */
    public function trialDays(Workspace $workspace): int
    {
        return (int) ReferralReward::query()->where('workspace_id', $workspace->id)->where('reward', ReferralRewardType::TrialDays)->where('status', ReferralRewardStatus::Granted)->sum('days');
    }

    /** Take a reward back: credits not spent yet, or the plan time; what was already used stays used. */
    public function revoke(ReferralReward $reward, string $reason): void
    {
        DB::transaction(function () use ($reward, $reason): void {
            $locked = ReferralReward::query()->whereKey($reward->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === ReferralRewardStatus::Revoked) {
                return;
            }

            $credits = $locked->credit_grant_id === null ? null : CreditGrant::query()->find($locked->credit_grant_id);
            $plan = $locked->plan_grant_id === null ? null : PlanGrant::query()->find($locked->plan_grant_id);

            if ($locked->balance_transaction_id !== null && $locked->workspace_id !== null) {
                $this->balance->add(Workspace::query()->findOrFail($locked->workspace_id), -(int) $locked->amount_cents, 'Referral reward taken back', "referral-reward:{$locked->id}:take-back");
            }

            if ($credits instanceof CreditGrant) {
                $this->wallet->revoke($credits, $reason);
            }

            if ($plan instanceof PlanGrant && $plan->status === PlanGrantStatus::Active) {
                $until = $plan->expires_at?->subDays($locked->days ?? 0);
                $plan->update($until?->isFuture() === true ? ['expires_at' => $until] : ['status' => PlanGrantStatus::Revoked]);
                $this->periods->sync(Workspace::query()->findOrFail($plan->workspace_id));
            }

            $locked->update(['status' => ReferralRewardStatus::Revoked, 'revoked_at' => now(), 'reason' => mb_substr($reason, 0, 250)]);
        });

        $reward->refresh();
    }

    /** Count the paying people a member has brought, leaving out those whose payment was taken back. */
    public function convertedBy(User $user): int
    {
        return Referral::query()->with('referred')->where('referrer_id', $user->id)->where('status', ReferralStatus::Converted)->get()
            ->reject(fn (Referral $referral): bool => $this->milestones->wasRefunded($referral))
            ->count();
    }

    /** Scale a reward value by the referrer's code multiplier. */
    private function scaled(?int $value, float $scale): ?int
    {
        return $value === null ? null : (int) round($value * $scale);
    }

    /** Trim a referrer's credits to what is left of their month, counting those given this month in place of plan time. */
    private function withinMonthlyCap(Referral $referral, ?int $credits, User $recipient): ?int
    {
        $cap = $referral->program->monthly_credit_cap;

        if ($cap === null || $credits === null) {
            return $credits;
        }

        $earned = (int) ReferralReward::query()->where('user_id', $recipient->id)->where('trigger', '!=', ReferralTrigger::Manual)->where('status', '!=', ReferralRewardStatus::Revoked)
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $query): Builder => $query->where('reward', ReferralRewardType::Credits)->where('created_at', '>=', now()->startOfMonth()))
                ->orWhere(fn (Builder $query): Builder => $query->where('reward', ReferralRewardType::PlanTime)->whereNotNull('credit_grant_id')->where('granted_at', '>=', now()->startOfMonth())))
            ->sum('credits');

        return max(0, min($credits, $cap - $earned));
    }

    /** Trim a referrer's plan time so the reward time still ahead of them stays within the programme's cap; the person who joined is never capped. */
    private function withinStackCap(ReferralReward $reward, Workspace $workspace, Plan $plan): int
    {
        $days = $reward->days ?? 0;
        $referral = $reward->referral;
        $cap = $referral instanceof Referral && $reward->user_id === $referral->referrer_id ? $referral->program->max_stacked_plan_days : null;

        if ($cap === null) {
            return $days;
        }

        $ahead = $this->runningGrant($workspace, $plan)?->expires_at;
        $left = $ahead?->isFuture() === true ? (int) ceil(now()->diffInDays($ahead)) : 0;

        return max(0, min($days, $cap - $left));
    }

    /** Put a workspace on a plan for some days, on top of reward time it still has there. */
    private function givePlanTime(Workspace $workspace, Plan $plan, int $days): PlanGrant
    {
        $running = $this->runningGrant($workspace, $plan);

        if ($running instanceof PlanGrant) {
            $running->forceFill(['expires_at' => ($running->expires_at ?? now())->addDays($days), 'end_reminded_at' => null])->save();

            return $running;
        }

        $grant = PlanGrant::query()->create(['workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'source' => PlanGrantSource::Referral, 'status' => PlanGrantStatus::Active, 'price_cents' => 0, 'currency' => config()->string('payments.currency'), 'granted_at' => now(), 'expires_at' => now()->addDays($days)]);
        // A fresh model, since this one remembers the plan it had before the grant.
        $this->periods->sync(Workspace::query()->findOrFail($workspace->id));

        return $grant;
    }

    /** Find the reward time a workspace still has on a plan. */
    private function runningGrant(Workspace $workspace, Plan $plan): ?PlanGrant
    {
        return PlanGrant::query()->where('workspace_id', $workspace->id)->where('plan_id', $plan->id)->where('source', PlanGrantSource::Referral)->where('status', PlanGrantStatus::Active)->where('expires_at', '>', now())->first();
    }
}
