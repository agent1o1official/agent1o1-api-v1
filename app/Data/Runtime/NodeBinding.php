<?php

declare(strict_types=1);

namespace App\Data\Runtime;

/**
 * An integration step a host lets its turns use as a tool: its type, the settings the member fixed, and the fields the model may set.
 *
 * A fixed setting always wins over the model's, and the model is never shown a field for it.
 */
final readonly class NodeBinding
{
    /**
     * @param  array<string, mixed>  $config
     * @param  ?list<string>  $exposedFields  null for every field
     */
    public function __construct(
        public string $type,
        public array $config = [],
        public ?array $exposedFields = null,
    ) {}
}
