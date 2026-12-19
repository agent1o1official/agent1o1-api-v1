<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Exceptions\ApiException;

/** Thrown when an AI spend limit stops new work. */
final class CostLimitReached extends ApiException
{
    public function __construct(
        public readonly string $limit,
        string $message,
    ) {
        parent::__construct($message);
    }

    /** Get the HTTP status: too many requests. */
    public function status(): int
    {
        return 429;
    }

    /**
     * Get which limit stopped the work.
     *
     * @return array{limit: string}
     */
    public function errors(): array
    {
        return ['limit' => $this->limit];
    }
}
