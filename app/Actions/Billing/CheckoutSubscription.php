<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CheckoutSession;
use App\Data\Billing\SubscriptionCheckout;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\TrialCreditPolicy;
use App\Services\Billing\Payments\PaymentManager;
use App\Services\Billing\Referrals\ReferralRewards;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Start paying for a plan.
 *
 * The plan's trial is given only when the trial checks allow: one per workspace and per person. Days earned by referring people make it longer.
 */
final readonly class CheckoutSubscription
{
    public function __construct(
        private PaymentManager $payments,
        private TrialCreditPolicy $trials,
        private ReferralRewards $rewards,
    ) {}

    /**
     * Open a checkout on the gateway asked for, or the default one; the buyer comes back to billing, or to the onboarding wizard's plan step.
     *
     * @throws BillingRequestRejected
     * @throws PaymentsUnavailable
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, Plan $plan, BillingInterval $interval, ?User $buyer = null, ?PaymentGateway $gateway = null, bool $returnToOnboarding = false): CheckoutSession
    {
        if (! $interval->isRecurring()) {
            throw new BillingRequestRejected("Interval [{$interval->value}] is not a recurring subscription.");
        }

        $live = $workspace->liveSubscription();

        if ($live instanceof Subscription && $live->status !== SubscriptionStatus::Incomplete) {
            throw new BillingRequestRejected('This workspace already has a subscription; change its plan instead.', 409);
        }

        $gateway = $this->payments->forPurchase($gateway);

        if (! $plan->isSoldOn($interval, $gateway)) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not sold {$interval->value} through {$gateway->label()}.");
        }

        if (! $plan->is_public) {
            throw new BillingRequestRejected("Plan [{$plan->slug}] is not on sale.");
        }

        $back = $returnToOnboarding ? config()->string('app.frontend_url').'/onboarding?step=choose_plan&checkout=' : config()->string('app.frontend_url')."/workspaces/{$workspace->slug}/billing?checkout=";

        $session = Cache::lock("billing:checkout:{$workspace->id}", 60)->block(10, function () use ($workspace, $plan, $interval, $buyer, $gateway, $back): CheckoutSession {
            $this->abandonOtherGateways($workspace, $gateway);

            return $this->payments->driver($gateway)->checkoutSubscription(new SubscriptionCheckout(
                workspace: $workspace,
                plan: $plan,
                interval: $interval,
                buyer: $buyer,
                trialDays: $this->trials->trialDeniedReason($workspace, $buyer) === null && $plan->trial_days > 0 ? $plan->trial_days + $this->rewards->trialDays($workspace) : 0,
                successUrl: $back.'success',
                cancelUrl: $back.'cancel',
            ));
        });

        return $session instanceof CheckoutSession ? $session : throw new LogicException('The checkout lock returned no session.');
    }

    /** Close a checkout left open on another gateway, so only one of them can be paid. */
    private function abandonOtherGateways(Workspace $workspace, PaymentGateway $chosen): void
    {
        foreach (PaymentGateway::cases() as $gateway) {
            if ($gateway !== $chosen && $this->payments->driver($gateway)->isConfigured()) {
                $this->payments->driver($gateway)->abandonCheckout($workspace);
            }
        }
    }
}
