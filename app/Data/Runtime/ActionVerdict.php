<?php

declare(strict_types=1);

namespace App\Data\Runtime;

use App\Enums\Runtime\Screening;

/** A host's verdict on one call, with the reason the person or model is given. */
final readonly class ActionVerdict
{
    public function __construct(
        public Screening $screening,
        public ?string $reason = null,
    ) {}
}
