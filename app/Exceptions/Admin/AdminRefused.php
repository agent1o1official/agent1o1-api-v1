<?php

declare(strict_types=1);

namespace App\Exceptions\Admin;

use App\Exceptions\ApiException;

/** Thrown when the super admin panel refuses something: a bad token, a blocked address, a locked account, or a rule such as keeping one owner. */
final class AdminRefused extends ApiException
{
    /**
     * @param  ?array<string, mixed>  $details
     */
    public function __construct(string $message, private readonly int $httpStatus = 403, private readonly ?array $details = null)
    {
        parent::__construct($message);
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return $this->httpStatus;
    }

    /**
     * Get details for the client.
     *
     * @return ?array<string, mixed>
     */
    public function errors(): ?array
    {
        return $this->details;
    }
}
