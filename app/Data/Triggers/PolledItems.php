<?php

declare(strict_types=1);

namespace App\Data\Triggers;

use Carbon\CarbonInterface;
use Closure;

/**
 * What one look at a polling trigger's source found, oldest first, and how to treat each item.
 *
 * Expanding an item may cost a call to the app, so it is done only for items not seen before.
 */
final readonly class PolledItems
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @param  Closure(array<string, mixed>): string  $idOf
     * @param  Closure(array<string, mixed>): array<string, mixed>  $expand
     * @param  Closure(array<string, mixed>): mixed  $cursorOf
     * @param  ?array<string, mixed>  $nextState  what a trigger that keeps state carries to its next poll
     */
    public function __construct(
        public array $items,
        public Closure $idOf,
        public Closure $expand,
        public Closure $cursorOf,
        public ?CarbonInterface $nextLookAt = null,
        public ?array $nextState = null,
    ) {}
}
