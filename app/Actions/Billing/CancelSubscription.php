<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Billing\CancellationOutcome;
use App\Enums\Billing\CancellationReason;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Billing\SubscriptionCancellation;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\CancellationOffers;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Support\Facades\Cache;
use LogicException;

/** Cancel a workspace's subscription at the end of what it paid for. */
final readonly class CancelSubscription
{
    public function __construct(
        private PaymentManager $payments,
        private CancellationOffers $offers,
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Schedule the end at the gateway, and record why; a reason is optional, so cancelling never depends on answering.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, ?User $user = null, ?CancellationReason $reason = null, ?string $comment = null): Subscription
    {
        // Held so a double submit can't cancel twice and record the reason twice.
        $canceled = Cache::lock("billing:cancel-subscription:{$workspace->id}", 30)->block(10, function () use ($workspace, $user, $reason, $comment): Subscription {
            // Should two ever be renewing, someone asking to cancel means to stop paying altogether.
            $renewing = $workspace->subscriptions()->billable()->whereNull('ends_at')->latest()->get();
            $subscription = $renewing->first() ?? $workspace->liveSubscription() ?? throw new BillingRequestRejected('This workspace has no subscription to cancel.', 404);

            if ($subscription->onGracePeriod()) {
                throw new BillingRequestRejected('This subscription is already cancelled.', 409);
            }

            $offerShown = $this->offers->offerFor($workspace, $reason);

            foreach ($renewing->slice(1) as $other) {
                $this->payments->driver($other->gateway)->cancel($other);
            }

            $subscription = $this->payments->driver($subscription->gateway)->cancel($subscription);

            SubscriptionCancellation::query()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $user?->id,
                'plan_id' => $subscription->plan_id,
                'interval' => $subscription->interval,
                'reason' => $reason,
                'comment' => $comment,
                'offer' => $offerShown?->type,
                'outcome' => CancellationOutcome::Canceled,
                'months_subscribed' => (int) $subscription->created_at?->diffInMonths(now()),
            ]);

            $this->recordAuditEvent->handle($workspace, AuditAction::SubscriptionCanceled, $subscription, ['reason' => $reason?->value]);

            return $subscription;
        });

        return $canceled instanceof Subscription ? $canceled : throw new LogicException('The cancellation lock returned no subscription.');
    }
}
