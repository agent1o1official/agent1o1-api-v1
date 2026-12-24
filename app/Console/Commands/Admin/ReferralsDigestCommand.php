<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralStatus;
use App\Models\Billing\Referral;
use App\Models\Billing\ReferralReward;
use App\Services\Admin\Alerts\AlertDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Tell the operators each morning when referrals need a look: rewards waiting for approval, or signups rejected in the last day; nothing on a quiet day. */
#[Signature('super-admin:referrals-digest')]
#[Description('Tell the operators about referral rewards awaiting approval and rejected signups')]
final class ReferralsDigestCommand extends Command
{
    /** Execute the console command. */
    public function handle(AlertDelivery $delivery): int
    {
        $awaiting = ReferralReward::query()->where('status', ReferralRewardStatus::AwaitingApproval)->count();
        $rejected = Referral::query()->where('status', ReferralStatus::Rejected)->where('rejected_at', '>=', now()->subDay())->count();
        $granted = ReferralReward::query()->where('status', ReferralRewardStatus::Granted)->where('granted_at', '>=', now()->subDay())->count();

        if ($awaiting === 0 && $rejected === 0) {
            $this->components->info('Nothing needs attention.');

            return self::SUCCESS;
        }

        $delivery->send('referrals_digest', "Referrals: {$awaiting} rewards awaiting approval, {$rejected} signups rejected in the last day", [
            'rewards_awaiting_approval' => $awaiting,
            'referrals_rejected_24h' => $rejected,
            'rewards_granted_24h' => $granted,
        ], 'info');
        $this->components->info('Digest sent.');

        return self::SUCCESS;
    }
}
