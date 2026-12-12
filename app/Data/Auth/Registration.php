<?php

declare(strict_types=1);

namespace App\Data\Auth;

/** What a person gives to create an account. */
final readonly class Registration
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}
}
