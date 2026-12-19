<?php

declare(strict_types=1);

namespace App\Data\Triggers;

use App\Enums\Triggers\TriggerType;

/** An event arriving for a trigger: how it came, what it carries, and the id that marks a redelivery. */
final readonly class IncomingEvent
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public TriggerType $source,
        public array $payload = [],
        public ?string $deliveryId = null,
        public ?string $snippet = null,
        public array $headers = [],
    ) {}
}
