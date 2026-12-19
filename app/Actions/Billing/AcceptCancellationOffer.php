<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Billing\CancellationOfferData;
use App\Enums\Billing\CancellationOffer;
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
use Illuminate\Support\Facades\Log;
use LogicException;

/** Keep a subscriber who takes the offer: apply the discount, or ask for help. */
final readonly class AcceptCancellationOffer
{
    public function __construct(
        private CancellationOffers $offers,
        private PaymentManager $payments,
        private RecordAuditEvent $recordAuditEvent,
    ) {}

    /**
     * Accept the offer, if it is still the one on offer for this reason.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, User $user, CancellationOffer $offer, CancellationReason $reason, ?string $comment = null): SubscriptionCancellation
    {
        $record = Cache::lock("billing:cancellation-offer:{$workspace->id}", 30)->block(10, function () use ($workspace, $user, $offer, $reason, $comment): SubscriptionCancellation {
            $available = $this->offers->offerFor($workspace, $reason);
            $subscription = $workspace->liveSubscription();

            if (! $offer->isAcceptable() || ! $available instanceof CancellationOfferData || $available->type !== $offer || ! $subscription instanceof Subscription) {
                throw new BillingRequestRejected('That offer is not available for this subscription.');
            }

            if ($offer === CancellationOffer::Discount) {
                $this->payments->driver($subscription->gateway)->applyRetentionDiscount($subscription, (int) $available->percentOff, (int) $available->months);
            } else {
                Log::warning("{$workspace->name} asked for help instead of cancelling", ['workspace_id' => $workspace->id, 'requested_by' => $user->email, 'comment' => $comment]);
            }

            $record = SubscriptionCancellation::query()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'plan_id' => $subscription->plan_id,
                'interval' => $subscription->interval,
                'reason' => $reason,
                'comment' => $comment,
                'offer' => $offer,
                'outcome' => $offer === CancellationOffer::Discount ? CancellationOutcome::DiscountAccepted : CancellationOutcome::HelpRequested,
                'discount_percent' => $available->percentOff,
                'discount_months' => $available->months,
                'months_subscribed' => (int) $subscription->created_at?->diffInMonths(now()),
            ]);

            $this->recordAuditEvent->handle($workspace, AuditAction::SubscriptionCancellationOfferAccepted, $subscription, ['offer' => $offer->value, 'reason' => $reason->value]);

            return $record;
        });

        return $record instanceof SubscriptionCancellation ? $record : throw new LogicException('The cancellation offer lock returned no record.');
    }
}
