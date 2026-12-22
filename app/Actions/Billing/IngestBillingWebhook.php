<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\CustomerDeleted;
use App\Data\Billing\OneTimePayment;
use App\Data\Billing\PaymentAttemptFailed;
use App\Data\Billing\PaymentReversed;
use App\Data\Billing\SubscriptionUpdate;
use App\Data\Billing\WebhookDelivery;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Models\Billing\ProcessedWebhookEvent;
use App\Models\Billing\WebhookFailure;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Handle one gateway webhook exactly once.
 *
 * The event is claimed before it is handled, so a redelivery running at the
 * same time is turned away; a failure releases the claim so the gateway's
 * retry can still succeed, and a claim whose worker died is taken over.
 */
final readonly class IngestBillingWebhook
{
    /** How long a claim holds before a redelivery may take it over. */
    private const int CLAIM_MINUTES = 10;

    public function __construct(
        private PaymentManager $payments,
        private ApplySubscriptionUpdate $applySubscriptionUpdate,
        private FulfilOneTimePayment $fulfilOneTimePayment,
        private ReversePayment $reversePayment,
        private ForgetGatewayCustomer $forgetGatewayCustomer,
        private RecordPaymentFailure $recordPaymentFailure,
    ) {}

    /**
     * Apply what the delivery reports, and get false when it was already handled.
     *
     * @throws BillingRequestRejected while another delivery of the event is still being handled, so the gateway sends it again
     * @throws Throwable
     */
    public function handle(WebhookDelivery $delivery): bool
    {
        $claim = $this->claim($delivery);

        if (! $claim instanceof ProcessedWebhookEvent) {
            return false;
        }

        try {
            foreach ($this->payments->webhooks($delivery->gateway)->events($delivery) as $event) {
                match (true) {
                    $event instanceof SubscriptionUpdate => $this->applySubscriptionUpdate->handle($event),
                    $event instanceof OneTimePayment => $this->fulfilOneTimePayment->handle($event),
                    $event instanceof PaymentReversed => $this->reversePayment->handle($event),
                    $event instanceof CustomerDeleted => $this->forgetGatewayCustomer->handle($event),
                    $event instanceof PaymentAttemptFailed => $this->recordPaymentFailure->handle($event),
                };
            }
        } catch (Throwable $exception) {
            $claim->delete();
            $this->recordFailure($delivery, $exception);

            throw $exception;
        }

        $claim->update(['completed_at' => now()]);

        WebhookFailure::query()->where('gateway', $delivery->gateway)->where('event_id', $delivery->eventId)->whereNull('resolved_at')->update(['resolved_at' => now()]);

        return true;
    }

    /**
     * Claim the event, or get null when it was already handled.
     *
     * @throws BillingRequestRejected
     */
    private function claim(WebhookDelivery $delivery): ?ProcessedWebhookEvent
    {
        try {
            return DB::transaction(fn (): ProcessedWebhookEvent => ProcessedWebhookEvent::query()->create([
                'gateway' => $delivery->gateway,
                'event_id' => $delivery->eventId,
                'type' => $delivery->type,
                'processed_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            $event = ProcessedWebhookEvent::query()->where('gateway', $delivery->gateway)->where('event_id', $delivery->eventId)->first();
        }

        if ($event !== null && $event->completed_at !== null) {
            return null;
        }

        $takenOver = $event !== null && ProcessedWebhookEvent::query()
            ->whereKey($event->id)
            ->whereNull('completed_at')
            ->where('processed_at', '<=', now()->subMinutes(self::CLAIM_MINUTES))
            ->update(['processed_at' => now()]) === 1;

        return $takenOver ? $event : throw new BillingRequestRejected('This event is still being handled; send it again shortly.', 409);
    }

    /** Keep a failed event with its payload, so super admins see it and can replay it. */
    private function recordFailure(WebhookDelivery $delivery, Throwable $exception): void
    {
        $failure = WebhookFailure::query()->firstOrNew(['gateway' => $delivery->gateway, 'event_id' => $delivery->eventId]);
        $failure->fill([
            'type' => $delivery->type,
            'payload' => $delivery->payload,
            'error' => Str::limit($exception->getMessage(), 1000, ''),
            'attempts' => $failure->exists ? $failure->attempts + 1 : 1,
            'first_failed_at' => $failure->exists ? $failure->first_failed_at : now(),
            'last_failed_at' => now(),
            'resolved_at' => null,
        ])->save();
    }
}
