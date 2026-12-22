<?php

declare(strict_types=1);

namespace App\Services\Billing\Referrals;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralStatus;
use App\Enums\Billing\ReferralTrigger;
use App\Events\Billing\ReferralSignupsSurged;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\ReferralRefused;
use App\Models\Auth\User;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Notifications\Billing\ReferralJoined;
use App\Services\Billing\Abuse\IdentitySignals;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A referral from link to paying customer. Steps only ever go forward, and each earns its rewards once.
 *
 * A link that doesn't count is still recorded, as rejected with the reason,
 * so the team can see and overrule it; the person who joined isn't told why.
 */
final readonly class Referrals
{
    /** How long someone who joined may take to start paying. */
    private const int FOLLOW_DAYS = 365;

    public function __construct(
        private ReferralCodes $codes,
        private ReferralFraud $fraud,
        private ReferralMilestones $milestones,
        private ReferralRewards $rewards,
        private IdentitySignals $signals,
        private SendNotification $send,
    ) {}

    /**
     * Join a new member to the person whose link they used, when they visited it recently enough.
     *
     * @param  array<string, mixed>  $source
     *
     * @throws ReferralRefused
     */
    public function claim(User $joined, string $code, array $source = [], ?CarbonInterface $visitedAt = null): Referral
    {
        $link = $this->codes->find($code) ?? throw new ReferralRefused('That referral link isn\'t valid.');
        $program = $this->codes->programFor($link) ?? throw new ReferralRefused('There is no referral programme right now.');

        if ($joined->created_at?->lt(now()->subHours($program->claim_hours)) === true) {
            throw new ReferralRefused('Referral links only work for new accounts.');
        }

        if ($visitedAt instanceof CarbonInterface && $program->attribution_window_days !== null && $visitedAt->lt(now()->subDays($program->attribution_window_days))) {
            throw new ReferralRefused('The visit to that referral link was too long ago.');
        }

        $referral = $this->record($program, $link, $joined, $source);

        $this->watchForBursts($program, $link);

        if ($referral->status !== ReferralStatus::Rejected) {
            $this->send->handle([$link->user], new ReferralJoined($joined));
            $this->advance($referral);
        }

        return $referral->refresh();
    }

    /**
     * Check the link and save the referral while the code is locked, so sign-ups arriving together can't get past its limits.
     *
     * @param  array<string, mixed>  $source
     *
     * @throws ReferralRefused
     */
    private function record(ReferralProgram $program, ReferralCode $link, User $joined, array $source): Referral
    {
        return DB::transaction(function () use ($program, $link, $joined, $source): Referral {
            if (! ReferralCode::query()->whereKey($link->id)->lockForUpdate()->firstOrFail()->isUsable()) {
                throw new ReferralRefused('That referral link isn\'t valid.');
            }

            $reason = $this->fraud->reason($program, $link->user, $joined);

            $referral = Referral::query()->createOrFirst(['referred_id' => $joined->id], [
                'program_id' => $program->id,
                'referrer_id' => $link->user_id,
                'status' => $reason === null ? ReferralStatus::Pending : ReferralStatus::Rejected,
                'rejection_reason' => $reason,
                'rejected_at' => $reason === null ? null : now(),
                'network_hash' => $this->signals->networkHash($joined),
                'source' => $source === [] ? null : $source,
            ]);

            if (! $referral->wasRecentlyCreated) {
                throw new ReferralRefused('A referral link was already used for this account.');
            }

            return $referral;
        });
    }

    /** Tell the operators when the link has signed up more people in the last hour than the programme allows before a look. */
    private function watchForBursts(ReferralProgram $program, ReferralCode $link): void
    {
        if ($program->velocity_alert_per_hour === null) {
            return;
        }

        $lastHour = Referral::query()->where('referrer_id', $link->user_id)->where('created_at', '>=', now()->subHour())->count();

        if ($lastHour >= $program->velocity_alert_per_hour) {
            event(new ReferralSignupsSurged($link, $lastHour));
        }
    }

    /** Move every open referral on and settle rewards, getting how many were given. */
    public function advanceAll(): int
    {
        foreach (Referral::query()->with(['program', 'referrer', 'referred'])->whereIn('status', [ReferralStatus::Pending, ReferralStatus::Verified, ReferralStatus::Activated])->where('created_at', '>=', now()->subDays(self::FOLLOW_DAYS))->lazyById(100) as $referral) {
            $this->advance($referral);
        }

        $this->withdrawRefunded();

        return $this->rewards->grantDue();
    }

    /** Move one referral as far as it has come. */
    public function advance(Referral $referral): void
    {
        if ($referral->status === ReferralStatus::Pending && (! $referral->program->require_verified_email || $referral->referred->hasVerifiedEmail())) {
            $this->reach($referral, ReferralStatus::Pending, ReferralStatus::Verified, 'verified_at', ReferralTrigger::Verified);
        }

        if ($referral->status === ReferralStatus::Verified && ($this->milestones->hasActivated($referral) || $this->milestones->hasPaid($referral->referred))) {
            $this->reach($referral, ReferralStatus::Verified, ReferralStatus::Activated, 'activated_at', ReferralTrigger::Activated);
        }

        if ($referral->status === ReferralStatus::Activated && $this->milestones->hasPaid($referral->referred)) {
            if ($referral->program->block_shared_card && $this->milestones->shareACard($referral->referrer, $referral->referred)) {
                $this->reject($referral, 'Both accounts use the same card.');

                return;
            }

            $this->reach($referral, ReferralStatus::Activated, ReferralStatus::Converted, 'converted_at', ReferralTrigger::FirstPayment, ReferralTrigger::Milestone);
        }
    }

    /** Rule a referral out and take back everything it earned. */
    public function reject(Referral $referral, string $reason): void
    {
        $referral->update(['status' => ReferralStatus::Rejected, 'rejected_at' => now(), 'rejection_reason' => mb_substr($reason, 0, 250)]);

        foreach ($referral->rewards()->where('status', '!=', ReferralRewardStatus::Revoked)->get() as $reward) {
            $this->rewards->revoke($reward, $reason);
        }
    }

    /** Put a rejected referral back where it had come to; rewards taken back stay back, and it earns from here on. */
    public function restore(Referral $referral): void
    {
        $referral->update([
            'status' => match (true) {
                $referral->converted_at !== null => ReferralStatus::Converted,
                $referral->activated_at !== null => ReferralStatus::Activated,
                $referral->verified_at !== null => ReferralStatus::Verified,
                default => ReferralStatus::Pending,
            },
            'rejected_at' => null,
            'rejection_reason' => null,
        ]);
    }

    /** Make one step, unless another worker already did. */
    private function reach(Referral $referral, ReferralStatus $from, ReferralStatus $to, string $column, ReferralTrigger ...$triggers): void
    {
        DB::transaction(function () use ($referral, $from, $to, $column, $triggers): void {
            $moved = Referral::query()->whereKey($referral->id)->where('status', $from)->update(['status' => $to, $column => now(), 'updated_at' => now()]) === 1;
            $referral->refresh()->load(['program', 'referrer', 'referred']);

            foreach ($moved ? $triggers : [] as $trigger) {
                $this->rewards->earn($referral, $trigger);
            }
        });
    }

    /** Take back at once what a refunded person's referral earned for their payments, instead of at the next pass. */
    public function withdrawRefundedFor(User $referred): void
    {
        $this->withdrawRefunded(Referral::query()->where('referred_id', $referred->id)->select('id'));
    }

    /**
     * Take back rewards given for payments that were refunded since.
     *
     * @param  ?Builder<Referral>  $only
     */
    private function withdrawRefunded(?Builder $only = null): void
    {
        $recent = ReferralReward::query()->when($only instanceof Builder, fn (Builder $query): Builder => $query->whereIn('referral_id', $only))->with('referral.referred')->whereIn('trigger', [ReferralTrigger::FirstPayment, ReferralTrigger::RepeatPayment, ReferralTrigger::Milestone])->where('status', ReferralRewardStatus::Granted)->where('granted_at', '>=', now()->subDays(90));

        foreach ($recent->lazyById(100) as $reward) {
            if ($reward->referral instanceof Referral && $this->milestones->wasRefunded($reward->referral)) {
                try {
                    $this->rewards->revoke($reward, 'The payment was refunded.');
                } catch (PaymentGatewayFailed $exception) {
                    report($exception);
                }
            }
        }
    }
}
