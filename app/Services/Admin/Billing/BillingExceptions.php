<?php

declare(strict_types=1);

namespace App\Services\Admin\Billing;

use App\Actions\Billing\ActivatePlanGrant;
use App\Actions\Billing\RevokePlanGrant;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The billing exceptions a super admin can make for a workspace: give or take back credits, comp plan time, and refund a payment.
 *
 * It calls the same wallet and actions the rest of billing uses and holds no
 * billing rules of its own; every change is audited with its reason.
 */
final readonly class BillingExceptions
{
    /** The grants that carry over between periods, so may be taken back. */
    private const array CARRY_OVER = [CreditGrantSource::Topup, CreditGrantSource::Promo, CreditGrantSource::Referral, CreditGrantSource::Admin];

    public function __construct(
        private AdminAudit $audit,
        private CreditWallet $wallet,
        private ActivatePlanGrant $activateGrant,
        private RevokePlanGrant $revokeGrant,
        private GatewayRefunds $refunds,
    ) {}

    /** Give a workspace credits that last until the expiry given, or for good. */
    public function grantCredits(SuperAdmin $actor, Workspace $workspace, int $credits, string $reason, ?CarbonInterface $expiresAt = null): CreditGrant
    {
        $before = $this->wallet->balance($workspace);
        $grant = $this->wallet->grant($workspace, CreditGrantSource::Admin, $credits, ['expires_at' => $expiresAt, 'reason' => Str::limit('Super admin '.$actor->email.': '.$reason, 200)]);
        $this->audit->record($actor, 'billing.credits.granted', $workspace, ['balance' => $before], ['balance' => $this->wallet->balance($workspace->refresh()), 'credit_grant_id' => $grant->id, 'expires_at' => $expiresAt?->toIso8601String()], $reason);

        return $grant;
    }

    /**
     * Take credits back from what is left of the carry-over grants, latest-expiring first; credits already spent can't be recovered.
     *
     * @throws AdminRefused
     */
    public function revokeCredits(SuperAdmin $actor, Workspace $workspace, int $credits, string $reason): int
    {
        $before = $this->wallet->balance($workspace);
        $recovered = DB::transaction(function () use ($workspace, $credits): int {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $left = $credits;
            $grants = CreditGrant::query()->where('workspace_id', $workspace->id)->whereIn('source', self::CARRY_OVER)->spendable()->reorder()
                ->orderByRaw('expires_at is not null')->latest('expires_at')->lockForUpdate()->get();

            foreach ($grants as $grant) {
                if ($left === 0) {
                    break;
                }

                $take = min($left, Cast::int($grant->getAttribute('remaining')));
                $grant->decrement('remaining', $take);
                $left -= $take;
            }

            return $credits - $left;
        });

        if ($recovered === 0) {
            throw new AdminRefused('This workspace has no carry-over credits left to take back.', 409);
        }

        $this->audit->record($actor, 'billing.credits.revoked', $workspace, ['balance' => $before], ['balance' => $this->wallet->balance($workspace->refresh()), 'requested' => $credits, 'recovered' => $recovered], $reason);

        return $recovered;
    }

    /** Comp a plan to a workspace until a date. */
    public function grantPlanTime(SuperAdmin $actor, Workspace $workspace, Plan $plan, CarbonInterface $expiresAt, PlanGrantSource $source, string $reason): PlanGrant
    {
        return DB::transaction(function () use ($actor, $workspace, $plan, $expiresAt, $source, $reason): PlanGrant {
            $grant = PlanGrant::query()->create(['workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'source' => $source, 'status' => PlanGrantStatus::Pending, 'price_cents' => 0, 'currency' => config()->string('payments.currency'), 'expires_at' => $expiresAt]);
            $this->activateGrant->handle($grant);
            $this->audit->record($actor, 'billing.plan_grant.created', $grant, null, ['workspace_id' => $workspace->id, 'plan' => $plan->slug, 'source' => $source->value, 'expires_at' => $expiresAt->toIso8601String()], $reason);

            return $grant->refresh();
        });
    }

    /** Withdraw a plan grant. */
    public function revokePlanGrant(SuperAdmin $actor, PlanGrant $grant, string $reason): PlanGrant
    {
        if ($grant->status === PlanGrantStatus::Revoked) {
            return $grant;
        }

        $previous = $grant->status->value;
        $this->revokeGrant->handle($grant);
        $this->audit->record($actor, 'billing.plan_grant.revoked', $grant, ['status' => $previous], ['status' => PlanGrantStatus::Revoked->value], $reason);

        return $grant->refresh();
    }

    /**
     * Refund a payment; a full refund of the payment that bought a plan grant also withdraws the grant, which would otherwise last for good.
     *
     * @return array{refund_id: string, plan_grant_revoked: bool}
     *
     * @throws AdminRefused
     */
    public function refund(SuperAdmin $actor, Workspace $workspace, string $paymentReference, ?int $amountCents, string $reason): array
    {
        $refundId = $this->refunds->refund($workspace, $paymentReference, $amountCents);
        $grant = $amountCents === null ? $workspace->planGrants()->where('payment_reference', $paymentReference)->where('status', PlanGrantStatus::Active)->first() : null;

        if ($grant instanceof PlanGrant) {
            $this->revokeGrant->handle($grant);
        }

        $this->audit->record($actor, 'billing.refunded', $workspace, null, ['payment_reference' => $paymentReference, 'refund_id' => $refundId, 'amount_cents' => $amountCents, 'plan_grant_revoked' => $grant instanceof PlanGrant], $reason);

        return ['refund_id' => $refundId, 'plan_grant_revoked' => $grant instanceof PlanGrant];
    }
}
