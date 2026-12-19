<?php

declare(strict_types=1);

namespace App\Services\Integrations\Options;

use Illuminate\Contracts\Support\Arrayable;

/**
 * One choice of a node setting: the value saved, and the label shown.
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class NodeOption implements Arrayable
{
    public string $label;

    public ?string $description;

    /**
     * Read the label and description from whatever an app returned; empty ones fall back.
     */
    public function __construct(
        public string|int $value,
        mixed $label = null,
        mixed $description = null,
    ) {
        $label = is_scalar($label) ? trim((string) $label) : '';
        $this->label = $label !== '' ? $label : (string) $value;
        $this->description = is_scalar($description) && (string) $description !== '' ? (string) $description : null;
    }

    /**
     * Get the choice as the builder reads it.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label,
            ...$this->description === null ? [] : ['description' => $this->description],
        ];
    }
}
