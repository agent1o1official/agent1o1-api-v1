<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\ApiException;
use Throwable;

/** Thrown when a gateway refuses or fails a request, carrying its own message. */
final class PaymentGatewayFailed extends ApiException
{
    public function __construct(
        public readonly PaymentGateway $gateway,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct("{$gateway->label()} could not complete the request: {$message}", 0, $previous);
    }

    /** Get the HTTP status: the upstream gateway failed. */
    public function status(): int
    {
        return 502;
    }

    /**
     * Get which gateway failed.
     *
     * @return array{reason: string, gateway: string}
     */
    public function errors(): array
    {
        return ['reason' => 'gateway_error', 'gateway' => $this->gateway->value];
    }
}
