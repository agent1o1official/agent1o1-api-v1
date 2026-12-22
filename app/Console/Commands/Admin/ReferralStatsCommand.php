<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Growth\ReferralStats;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Show how referrals do across every programme. */
#[Signature('referrals:stats {--days=30 : How many days back to count}')]
#[Description('Show how referrals are doing')]
final class ReferralStatsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ReferralStats $stats): int
    {
        $days = max(1, min(3650, Cast::int($this->option('days'))));
        $numbers = $stats->get($days);

        $this->components->info("Referrals over the last {$days} days");
        $this->table(['Measure', 'Value'], [
            ['Link visits', $numbers['visits']],
            ['Sign-ups', $numbers['signups']],
            ['Rejected', $numbers['rejected']],
            ['Activation rate', round($numbers['activation_rate'] * 100, 1).'%'],
            ['Conversion rate', round($numbers['conversion_rate'] * 100, 1).'%'],
            ['Credits given', number_format($numbers['credits_given'])],
            ['Plan days given', number_format($numbers['plan_days_given'])],
            ['Invoice credit given', '$'.number_format($numbers['invoice_credit_cents_given'] / 100, 2)],
            ['Rewards taken back', $numbers['rewards_revoked']],
            ['Rewards awaiting approval', $numbers['rewards_awaiting_approval']],
        ]);

        if ($numbers['top_referrers'] !== []) {
            $this->table(['Top referrer', 'Paying people'], array_map(fn (array $row): array => [$row['email'] ?? $row['user_id'], $row['converted']], $numbers['top_referrers']));
        }

        return self::SUCCESS;
    }
}
