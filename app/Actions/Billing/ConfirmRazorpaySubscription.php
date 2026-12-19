<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\Razorpay\RazorpayClient;
use App\Services\Billing\Payments\Razorpay\RazorpaySignature;
use App\Services\Billing\Payments\Razorpay\RazorpaySubscriptionMapper;

/**
 * Settle a Razorpay checkout the moment the modal reports success, without waiting for the webhook.
 *
 * The signature proves the report came from Razorpay; the subscription is then read from Razorpay itself.
 */
final readonly class ConfirmRazorpaySubscription
{
    public function __construct(
        private RazorpayClient $client,
        private RazorpaySignature $signature,
        private RazorpaySubscriptionMapper $mapper,
        private ApplySubscriptionUpdate $applySubscriptionUpdate,
    ) {}

    /**
     * Check the payment signature and apply the subscription as Razorpay reports it.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, string $subscriptionId, string $paymentId, string $signature): Subscription
    {
        if (! $this->signature->validSubscriptionPayment($subscriptionId, $paymentId, $signature)) {
            throw new BillingRequestRejected('The payment signature is invalid.');
        }

        $workspace->subscriptions()->where('gateway', PaymentGateway::Razorpay)->where('gateway_id', $subscriptionId)->firstOrFail();

        $entity = $this->client->get("subscriptions/{$subscriptionId}");

        return $this->applySubscriptionUpdate->handle(new SubscriptionUpdate(PaymentGateway::Razorpay, $this->mapper->attributes($entity), $workspace->id))
            ?? throw new BillingRequestRejected('Subscription not found.', 404);
    }
}
