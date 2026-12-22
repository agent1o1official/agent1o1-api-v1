<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\ApiException;
use Throwable;

/** Thrown when a charge may or may not have gone through, so it must not be tried again unchecked. */
final class ChargeUnconfirmed extends ApiException
{
    public function __construct(
        public readonly PaymentGateway $gateway,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct("{$gateway->label()} did not confirm the charge: {$message}", 0, $previous);
    }

    /** Get the HTTP status: the upstream gateway failed. */
    public function status(): int
    {
        return 502;
    }
}
