<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;

/** Where the customer finishes paying: a hosted page to redirect to, or options for Razorpay's modal. */
final readonly class CheckoutSession
{
    /**
     * @param  ?array<string, mixed>  $modal
     */
    private function __construct(
        public PaymentGateway $gateway,
        public string $reference,
        public ?string $url,
        public ?array $modal,
    ) {}

    /** Make a checkout finished on the gateway's own page. */
    public static function redirect(PaymentGateway $gateway, string $reference, string $url): self
    {
        return new self($gateway, $reference, $url, null);
    }

    /**
     * Make a checkout finished in an embedded modal.
     *
     * @param  array<string, mixed>  $options
     */
    public static function modal(PaymentGateway $gateway, string $reference, array $options): self
    {
        return new self($gateway, $reference, null, $options);
    }

    /**
     * Get the checkout for the API: the client branches on flow alone.
     *
     * @return array{gateway: string, flow: string, reference: string, url: ?string, options: ?array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'gateway' => $this->gateway->value,
            'flow' => $this->url !== null ? 'redirect' : 'modal',
            'reference' => $this->reference,
            'url' => $this->url,
            'options' => $this->modal,
        ];
    }
}
