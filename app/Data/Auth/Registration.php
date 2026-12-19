<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** What a person gives to create an account, and the referral link they came from. */
final readonly class Registration
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public ?string $referralCode = null,
        public ?string $referralVisitorId = null,
    ) {}
}
