<?php

declare(strict_types=1);

namespace App\Data\Ai;

/** A workspace AI key a call may use, without the key itself. */
final readonly class CredentialRef
{
    public function __construct(
        public string $id,
        public string $provider,
        public bool $personal,
        public ?string $ownerId,
        public ?int $tokenExpiresAt,
    ) {}

    /** Determine whether its token runs out within the given seconds. */
    public function expiresWithin(int $seconds): bool
    {
        return $this->tokenExpiresAt !== null && $this->tokenExpiresAt <= now()->getTimestamp() + $seconds;
    }
}
