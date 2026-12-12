<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Exceptions\ApiException;

/** Thrown when a billing request can't be done as asked, such as a plan that isn't on sale. */
final class BillingRequestRejected extends ApiException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 422,
    ) {
        parent::__construct($message);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->statusCode;
    }
}
