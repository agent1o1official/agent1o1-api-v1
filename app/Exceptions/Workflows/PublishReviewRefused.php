<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Exceptions\ApiException;

/** Thrown when a publish, review request or review can't happen as asked. */
final class PublishReviewRefused extends ApiException
{
    public function __construct(string $message, private readonly int $status = 409)
    {
        parent::__construct($message);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->status;
    }
}
