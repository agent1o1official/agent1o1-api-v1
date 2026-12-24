<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\OneTimePayment;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\CreditPack;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\Razorpay\RazorpayClient;
use App\Services\Billing\Payments\Razorpay\RazorpaySignature;

/**
 * Settle a Razorpay one-time purchase the moment the modal reports success.
 *
 * Until Razorpay has captured the payment the purchase stays pending, and the webhook completes it.
 */
final readonly class ConfirmRazorpayOrder
{
    public function __construct(
        private RazorpayClient $client,
        private RazorpaySignature $signature,
        private FulfilOneTimePayment $fulfilOneTimePayment,
    ) {}

    /**
     * Check the payment signature and fulfil the purchase once Razorpay says the order is paid.
     *
     * @throws BillingRequestRejected
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, string $orderId, string $paymentId, string $signature): CreditPack|PlanGrant
    {
        if (! $this->signature->validOrderPayment($orderId, $paymentId, $signature)) {
            throw new BillingRequestRejected('The payment signature is invalid.');
        }

        $purchase = $workspace->creditPacks()->where('checkout_reference', $orderId)->first()
            ?? $workspace->planGrants()->where('checkout_reference', $orderId)->first()
            ?? throw new BillingRequestRejected('Purchase not found.', 404);

        if (($this->client->get("orders/{$orderId}")['status'] ?? null) === 'paid') {
            $this->fulfilOneTimePayment->handle(new OneTimePayment(
                gateway: PaymentGateway::Razorpay,
                purchase: $purchase instanceof CreditPack ? OneTimePurchase::CreditPack : OneTimePurchase::PlanGrant,
                purchaseId: $purchase->id,
                paymentReference: $paymentId,
                checkoutReference: $orderId,
            ));
        }

        return $purchase->refresh();
    }
}
