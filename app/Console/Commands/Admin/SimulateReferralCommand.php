<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\ManagesReferrals;
use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Billing\ReferralProgram;
use App\Services\Billing\Referrals\ReferralSimulator;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Try a referral programme without anyone joining. */
#[Signature('referrals:simulate
    {program : The programme\'s name or id}
    {trigger : verified, activated, first_payment, repeat_payment or milestone}
    {--paying=1 : How many paying people the referrer has brought}
    {--credits-this-month=0 : How many credits they already earned this month}
    {--payment-cents= : Try the rules\' payment conditions with a subscription payment of this much}
    {--interval=monthly : How often that payment comes: monthly, quarterly or yearly}
    {--payment-number=1 : Which of their payments it is}')]
#[Description('Show what a referral programme would give for a step, without giving it')]
final class SimulateReferralCommand extends Command
{
    use ManagesReferrals;

    /** Execute the console command. */
    public function handle(ReferralSimulator $simulator): int
    {
        return $this->attempt(function () use ($simulator): bool {
            $trigger = ReferralTrigger::tryFrom($this->named('trigger') ?? '');

            if (! $trigger instanceof ReferralTrigger || $trigger === ReferralTrigger::Manual) {
                return $this->refuse('Unknown trigger. Use verified, activated, first_payment, repeat_payment or milestone.');
            }

            $program = $this->findProgram($this->named('program'));

            if (! $program instanceof ReferralProgram) {
                return false;
            }

            $cents = $this->text('payment-cents');
            $payment = $cents === null ? null : new ReferralPayment('subscription', max(0, Cast::int($cents)), BillingInterval::tryFrom($this->text('interval') ?? ''), max(1, Cast::int($this->option('payment-number'))));
            $results = $simulator->simulate($program, $trigger, max(0, Cast::int($this->option('paying'))), max(0, Cast::int($this->option('credits-this-month'))), $payment);
            $this->table(['Rule', 'For', 'Applies', 'Credits', 'Days', 'Cents', 'Then', 'After days'], array_map(fn (array $result): array => [
                $result['name'], $result['recipient'], $result['applies'] ? 'yes' : "no: {$result['why_not']}", $result['credits'] ?? '-', $result['days'] ?? '-', $result['amount_cents'] ?? '-', $result['status'], $result['given_after_days'],
            ], $results));

            return true;
        });
    }
}
