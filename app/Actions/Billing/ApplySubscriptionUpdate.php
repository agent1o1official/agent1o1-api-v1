<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\PaymentCard;
use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\TrialCreditPolicy;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Mirror a gateway's news about a subscription, check a starting trial's card, and keep the workspace's credits on its plan and cycle. */
final readonly class ApplySubscriptionUpdate
{
    public function __construct(
        private UsagePeriods $usagePeriods,
        private TrialCreditPolicy $trials,
        private PaymentManager $payments,
    ) {}

    /** Save the subscription as the gateway sees it; an update for an unknown workspace is logged and skipped. */
    public function handle(SubscriptionUpdate $update): ?Subscription
    {
        $gatewayId = $update->attributes['gateway_id'];
        $existing = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->first();
        $workspace = $existing->workspace ?? $this->findWorkspace($update);

        if ($workspace === null) {
            Log::warning('Billing webhook for an unknown subscription', ['gateway' => $update->gateway->value, 'subscription' => $gatewayId]);

            return null;
        }

        $subscription = DB::transaction(function () use ($update, $workspace, $gatewayId): Subscription {
            $customerId = $update->attributes['gateway_customer_id'];

            if ($customerId !== null) {
                BillingCustomer::query()->firstOrCreate(
                    ['workspace_id' => $workspace->id, 'gateway' => $update->gateway],
                    ['gateway_customer_id' => $customerId],
                );
            }

            $subscription = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->lockForUpdate()->first()
                ?? new Subscription(['workspace_id' => $workspace->id, 'gateway' => $update->gateway]);

            $attributes = array_filter($update->attributes, fn (mixed $value, string $key): bool => $value !== null || $key === 'ends_at', ARRAY_FILTER_USE_BOTH);

            $subscription->forceFill($attributes)->save();

            return $subscription;
        });

        $trialStarting = $existing?->status !== SubscriptionStatus::Trialing && $subscription->status === SubscriptionStatus::Trialing;

        if ($trialStarting && $update->card instanceof PaymentCard) {
            $this->checkTrialCard($workspace, $subscription, $update->card);
        }

        $this->usagePeriods->sync(Workspace::query()->findOrFail($workspace->id));

        return $subscription;
    }

    /** Find the workspace from the id our checkout stamped on the subscription, or from its gateway customer. */
    private function findWorkspace(SubscriptionUpdate $update): ?Workspace
    {
        $workspace = $update->workspaceId === null ? null : Workspace::query()->find($update->workspaceId);
        $customerId = $update->attributes['gateway_customer_id'];

        if ($workspace !== null || $customerId === null) {
            return $workspace;
        }

        return BillingCustomer::query()->where('gateway', $update->gateway)->where('gateway_customer_id', $customerId)->first()?->workspace;
    }

    /** Check the card a trial started with; a refused card ends the trial now, or cancels it where the gateway can't. */
    private function checkTrialCard(Workspace $workspace, Subscription $subscription, PaymentCard $card): void
    {
        $reason = $this->trials->checkCard($workspace, $subscription, $card);

        if ($reason === null) {
            return;
        }

        $this->payments->driver($subscription->gateway)->endTrial($subscription);

        Log::info('Trial ended at start', ['workspace_id' => $workspace->id, 'gateway' => $subscription->gateway->value, 'reason' => $reason]);
    }
}
