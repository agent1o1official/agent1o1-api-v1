<?php

declare(strict_types=1);

namespace App\Data\Billing;

/** What a payment gateway can do beyond taking a payment. */
final readonly class GatewayCapabilities
{
    public function __construct(
        public bool $billingPortal,
        public bool $resume,
    ) {}

    /**
     * Get the capabilities for the API.
     *
     * @return array{billing_portal: bool, resume: bool}
     */
    public function toArray(): array
    {
        return ['billing_portal' => $this->billingPortal, 'resume' => $this->resume];
    }
}
