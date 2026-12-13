<?php

declare(strict_types=1);

namespace App\Exceptions\Pages;

use App\Exceptions\ApiException;

/** Thrown when a page can't be changed that way: it was edited elsewhere, has no version B, or isn't ready to publish. */
final class PageChangeRefused extends ApiException
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(
        string $message,
        private readonly int $httpStatus = 422,
        public readonly array $problems = [],
    ) {
        parent::__construct($message);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->httpStatus;
    }

    /**
     * Get what stops the change.
     *
     * @return array{problems: list<string>}|null
     */
    public function errors(): ?array
    {
        return $this->problems === [] ? null : ['problems' => $this->problems];
    }
}
