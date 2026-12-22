<?php

declare(strict_types=1);

namespace App\Services\Admin\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\Razorpay\RazorpayClient;
use App\Services\Integrations\Nodes\Cast;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

/**
 * The one place super admins give money back through a gateway, read off the payment id: a Stripe payment intent (pi_) or a Razorpay payment (pay_).
 *
 * A payment that isn't the workspace's own is refused: Stripe's carries the
 * customer, and a Razorpay one must match a purchase or the customer on file.
 */
final readonly class GatewayRefunds
{
    public function __construct(private StripeClient $stripe, private RazorpayClient $razorpay) {}

    /**
     * Refund a payment in full, or part of it, getting the gateway's refund id.
     *
     * @throws AdminRefused
     */
    public function refund(Workspace $workspace, string $paymentReference, ?int $amountCents): string
    {
        return str_starts_with($paymentReference, 'pay_') ? $this->razorpay($workspace, $paymentReference, $amountCents) : $this->stripe($workspace, $paymentReference, $amountCents);
    }

    /**
     * Refund through Stripe.
     *
     * @throws AdminRefused
     */
    private function stripe(Workspace $workspace, string $paymentIntentId, ?int $amountCents): string
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customerId === null) {
            throw new AdminRefused('This workspace has no Stripe customer, so there is nothing to refund.', 409);
        }

        try {
            $intent = $this->stripe->paymentIntents->retrieve($paymentIntentId);
        } catch (InvalidRequestException) {
            throw new AdminRefused('Stripe has no such payment.', 404);
        } catch (ApiErrorException $e) {
            throw new AdminRefused('Stripe could not be reached: '.$e->getMessage(), 502);
        }

        try {
            $owner = is_string($intent->customer) ? $intent->customer : $intent->customer?->id;

            if ($owner !== $customerId) {
                throw new AdminRefused('That payment does not belong to this workspace.', 422);
            }

            return $this->stripe->refunds->create(array_filter(['payment_intent' => $paymentIntentId, 'amount' => $amountCents]))->id;
        } catch (InvalidRequestException $e) {
            throw new AdminRefused('Stripe refused the refund: '.$e->getMessage(), 422);
        } catch (ApiErrorException $e) {
            throw new AdminRefused('Stripe refused the refund: '.$e->getMessage(), 502);
        }
    }

    /**
     * Refund through Razorpay.
     *
     * @throws AdminRefused
     */
    private function razorpay(Workspace $workspace, string $paymentId, ?int $amountCents): string
    {
        $payment = $this->razorpay->get("payments/{$paymentId}");
        $customerId = $workspace->billingCustomerId(PaymentGateway::Razorpay);
        $ours = $workspace->creditPacks()->where('payment_reference', $paymentId)->exists()
            || $workspace->planGrants()->where('payment_reference', $paymentId)->exists()
            || ($customerId !== null && ($payment['customer_id'] ?? null) === $customerId);

        if (! $ours) {
            throw new AdminRefused('That payment does not belong to this workspace.', 422);
        }

        return Cast::string($this->razorpay->post("payments/{$paymentId}/refund", array_filter(['amount' => $amountCents]))['id'] ?? '');
    }
}
