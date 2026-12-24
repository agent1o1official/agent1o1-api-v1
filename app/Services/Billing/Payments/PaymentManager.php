<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments;

use App\Contracts\Billing\PaymentDriver;
use App\Contracts\Billing\WebhookHandler;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\PaymentsUnavailable;
use App\Services\Billing\Payments\Razorpay\RazorpayGateway;
use App\Services\Billing\Payments\Razorpay\RazorpayWebhookHandler;
use App\Services\Billing\Payments\Stripe\StripeGateway;
use App\Services\Billing\Payments\Stripe\StripeWebhookHandler;
use Illuminate\Contracts\Container\Container;

/**
 * Pick the payment gateway for a purchase, and its driver and webhook handler.
 *
 * A gateway takes new payments when it is enabled and has its keys.
 */
final readonly class PaymentManager
{
    public function __construct(
        private Container $container,
    ) {}

    /** Get a gateway's driver. */
    public function driver(PaymentGateway $gateway): PaymentDriver
    {
        return $this->container->make(match ($gateway) {
            PaymentGateway::Stripe => StripeGateway::class,
            PaymentGateway::Razorpay => RazorpayGateway::class,
        });
    }

    /** Get a gateway's webhook handler. */
    public function webhooks(PaymentGateway $gateway): WebhookHandler
    {
        return $this->container->make(match ($gateway) {
            PaymentGateway::Stripe => StripeWebhookHandler::class,
            PaymentGateway::Razorpay => RazorpayWebhookHandler::class,
        });
    }

    /** Determine whether a gateway can take a new payment now. */
    public function acceptsPayments(PaymentGateway $gateway): bool
    {
        return (bool) config("payments.gateways.{$gateway->value}.enabled", false) && $this->driver($gateway)->isConfigured();
    }

    /**
     * Get the gateways that take payments now, in display order.
     *
     * @return list<PaymentGateway>
     */
    public function available(): array
    {
        return array_values(array_filter(PaymentGateway::cases(), $this->acceptsPayments(...)));
    }

    /** Get the gateway offered first: the configured default when available, else the first available. */
    public function default(): ?PaymentGateway
    {
        $available = $this->available();
        $configured = PaymentGateway::tryFrom(config()->string('payments.default_gateway', ''));

        return $configured !== null && in_array($configured, $available, true) ? $configured : ($available[0] ?? null);
    }

    /**
     * Get the gateway a new purchase goes through: the one asked for, or the default.
     *
     * @throws PaymentsUnavailable
     * @throws BillingRequestRejected
     */
    public function forPurchase(?PaymentGateway $requested = null): PaymentGateway
    {
        $default = $this->default() ?? throw new PaymentsUnavailable;

        if ($requested instanceof PaymentGateway && ! $this->acceptsPayments($requested)) {
            throw new BillingRequestRejected("{$requested->label()} payments are not available right now.");
        }

        return $requested ?? $default;
    }

    /**
     * Get the block the billing API sends so the client can show a gateway picker.
     *
     * @return array{enabled: bool, default_gateway: ?string, currency: string, gateways: list<array{id: string, label: string, payment_methods: string, checkout_flow: string}>}
     */
    public function summary(): array
    {
        return [
            'enabled' => $this->available() !== [],
            'default_gateway' => $this->default()?->value,
            'currency' => config()->string('payments.currency'),
            'gateways' => array_map(fn (PaymentGateway $gateway): array => [
                'id' => $gateway->value,
                'label' => $gateway->label(),
                'payment_methods' => $gateway->paymentMethodsLabel(),
                'checkout_flow' => $gateway->checkoutFlow(),
            ], $this->available()),
        ];
    }
}
