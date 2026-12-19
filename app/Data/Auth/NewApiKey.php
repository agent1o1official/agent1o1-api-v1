<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Models\Auth\ApiKey;

/** A key that was just created, with the only copy of its plain text. */
final readonly class NewApiKey
{
    public function __construct(
        public ApiKey $apiKey,
        public string $plainTextKey,
    ) {}
}
