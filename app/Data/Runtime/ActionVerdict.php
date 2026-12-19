<?php

declare(strict_types=1);

namespace App\Data\Runtime;

use App\Enums\Runtime\Screening;
use Carbon\CarbonInterface;

/** A host's verdict on one call, with the reason the person or model is given, the safety check's finding when one ran, when asking runs out, and who may decide. */
final readonly class ActionVerdict
{
    /**
     * @param  ?array{level: 'clear'|'caution'|'block', reasons: list<string>}  $safety
     * @param  list<string>  $approverIds  the members who may decide; the host's default when empty
     */
    public function __construct(
        public Screening $screening,
        public ?string $reason = null,
        public ?array $safety = null,
        public ?CarbonInterface $expiresAt = null,
        public array $approverIds = [],
    ) {}
}
