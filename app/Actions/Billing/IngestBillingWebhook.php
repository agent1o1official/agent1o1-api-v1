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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Handle one gateway webhook exactly once.
 *
 * A lock holds off a redelivery running at the same time, and the event is only
 * remembered once it was handled, so one cut short by a crash or a timeout is
 * handled again when the gateway retries it.
 */
final readonly class IngestBillingWebhook
{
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
     * @throws BillingRequestRejected when another request is still handling it, so the gateway sends it again.
     * @throws Throwable
     */
    public function handle(WebhookDelivery $delivery): bool
    {
        $lock = Cache::lock("billing-webhook:{$delivery->gateway->value}:{$delivery->eventId}", 300);

        if (! $lock->get()) {
            throw new BillingRequestRejected('This webhook is still being handled; send it again.', 409);
        }

        try {
            return $this->handleOnce($delivery);
        } finally {
            $lock->release();
        }
    }

    /**
     * Handle the delivery unless it was handled before, and remember it once it was.
     *
     * @throws Throwable
     */
    private function handleOnce(WebhookDelivery $delivery): bool
    {
        if (ProcessedWebhookEvent::query()->where('gateway', $delivery->gateway)->where('event_id', $delivery->eventId)->exists()) {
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
            $this->recordFailure($delivery, $exception);

            throw $exception;
        }

        ProcessedWebhookEvent::query()->createOrFirst(
            ['gateway' => $delivery->gateway, 'event_id' => $delivery->eventId],
            ['type' => $delivery->type, 'processed_at' => now()],
        );

        WebhookFailure::query()->where('gateway', $delivery->gateway)->where('event_id', $delivery->eventId)->whereNull('resolved_at')->update(['resolved_at' => now()]);

        return true;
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
