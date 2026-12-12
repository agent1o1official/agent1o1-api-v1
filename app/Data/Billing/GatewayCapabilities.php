<?php

declare(strict_types=1);

namespace App\Data\Billing;

/** What a payment gateway can do beyond taking a payment. */
final readonly class GatewayCapabilities
{
    public function __construct(
        public bool $billingPortal,
        public bool $resume,
        public bool $retentionDiscount,
    ) {}

    /**
     * Get the capabilities for the API.
     *
     * @return array{billing_portal: bool, resume: bool, retention_discount: bool}
     */
    public function toArray(): array
    {
        return ['billing_portal' => $this->billingPortal, 'resume' => $this->resume, 'retention_discount' => $this->retentionDiscount];
    }
}
