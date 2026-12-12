<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Exceptions\ApiException;

/** Thrown when no gateway can take a payment right now. */
final class PaymentsUnavailable extends ApiException
{
    public function __construct()
    {
        parent::__construct('Purchases are not available right now.');
    }

    /** Get the HTTP status: service unavailable. */
    public function status(): int
    {
        return 503;
    }

    /**
     * Get the reason code.
     *
     * @return array{reason: string}
     */
    public function errors(): array
    {
        return ['reason' => 'payments_unavailable'];
    }
}
