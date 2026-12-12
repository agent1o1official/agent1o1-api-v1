<?php

declare(strict_types=1);

namespace App\Services\Integrations\Options;

use Illuminate\Contracts\Support\Arrayable;

/**
 * One page of choices, and the cursor of the next page when there is one.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class NodeOptionsPage implements Arrayable
{
    /** @var list<NodeOption> */
    public array $options;

    public ?string $nextCursor;

    /**
     * @param  iterable<NodeOption>  $options
     * @param  mixed  $nextCursor  the next page's cursor as the app returned it; empty means no more pages
     */
    public function __construct(iterable $options, mixed $nextCursor = null)
    {
        $this->options = array_values([...$options]);
        $this->nextCursor = is_scalar($nextCursor) && (string) $nextCursor !== '' ? (string) $nextCursor : null;
    }

    /**
     * Get the page as the builder reads it.
     *
     * @return array{options: list<array<string, string|int>>, next_cursor: ?string}
     */
    public function toArray(): array
    {
        return [
            'options' => array_map(fn (NodeOption $option): array => $option->toArray(), $this->options),
            'next_cursor' => $this->nextCursor,
        ];
    }
}
