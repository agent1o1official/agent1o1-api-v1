<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\ChargeUnconfirmed;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Bill the overage credits of a workspace's ended periods.
 *
 * The credits are marked billed before the gateway is asked, so two runs
 * can't bill them twice; a failed charge puts them back for the next run, and
 * one the gateway never confirmed stays billed for someone to check.
 */
final readonly class BillOverage
{
    public function __construct(
        private CreditOverage $overage,
        private PaymentManager $payments,
    ) {}

    /** Charge for the unbilled overage, or do nothing when it is under the minimum invoice. */
    public function handle(Workspace $workspace): ?OverageInvoice
    {
        $gateway = $workspace->subscriptions()->billable()->latest()->first()->gateway ?? ($workspace->billingCustomerId(PaymentGateway::Stripe) === null ? null : PaymentGateway::Stripe);

        if ($gateway === null) {
            return null;
        }

        $invoice = DB::transaction(function () use ($workspace, $gateway): ?OverageInvoice {
            $periods = UsagePeriod::query()
                ->where('workspace_id', $workspace->id)
                ->where('ends_at', '<=', now())
                ->whereColumn('overage_credits_used', '>', 'overage_credits_billed')
                ->lockForUpdate()
                ->get();

            $credits = (int) $periods->sum(fn (UsagePeriod $period): int => $period->overage_credits_used - $period->overage_credits_billed);
            $amount = $this->overage->priceInCents($credits);

            if ($credits === 0 || $amount < config()->integer('billing.overage.minimum_invoice_cents')) {
                return null;
            }

            $shares = $periods->mapWithKeys(fn (UsagePeriod $period): array => [$period->id => $period->overage_credits_used - $period->overage_credits_billed])->all();

            foreach ($periods as $period) {
                $period->update(['overage_credits_billed' => $period->overage_credits_used]);
            }

            return OverageInvoice::query()->create([
                'workspace_id' => $workspace->id,
                'gateway' => $gateway,
                'credits' => $credits,
                'amount_cents' => $amount,
                'periods' => $shares,
                'status' => 'pending',
            ]);
        });

        if ($invoice === null) {
            return null;
        }

        try {
            $reference = $this->payments->driver($gateway)->chargeOverage(
                $workspace,
                number_format($invoice->credits).' overage credits',
                $invoice->amount_cents,
                $invoice->id,
            );
        } catch (ChargeUnconfirmed $exception) {
            // The credits stay billed until someone checks the gateway: billing twice is worse than billing late.
            $invoice->update(['status' => 'unconfirmed', 'failure' => $exception->getMessage()]);

            throw $exception;
        } catch (Throwable $exception) {
            $this->release($invoice, $exception->getMessage());

            throw $exception;
        }

        $invoice->update(['status' => 'paid', 'invoice_reference' => $reference]);

        return $invoice;
    }

    /** Put the credits back as unbilled, so the next run tries again. */
    private function release(OverageInvoice $invoice, string $failure): void
    {
        DB::transaction(function () use ($invoice, $failure): void {
            foreach ($invoice->periods as $periodId => $credits) {
                UsagePeriod::query()->whereKey($periodId)->decrement('overage_credits_billed', $credits);
            }

            $invoice->update(['status' => 'failed', 'failure' => $failure]);
        });
    }
}
