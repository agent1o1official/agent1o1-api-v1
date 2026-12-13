<?php

declare(strict_types=1);

namespace App\Data\Runtime;

use App\Enums\Runtime\Screening;

/** A host's verdict on one call, with the reason the person or model is given, and the safety check's finding when one ran. */
final readonly class ActionVerdict
{
    /**
     * @param  ?array{level: 'clear'|'caution'|'block', reasons: list<string>}  $safety
     */
    public function __construct(
        public Screening $screening,
        public ?string $reason = null,
        public ?array $safety = null,
    ) {}
}
