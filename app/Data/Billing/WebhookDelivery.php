<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;

/** One webhook a gateway sent, before it is turned into billing events. */
final readonly class WebhookDelivery
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public PaymentGateway $gateway,
        public string $eventId,
        public string $type,
        public array $payload,
    ) {}
}
