<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\ChannelType;

/** What to save on a notification channel; what is null was not given and stays as it is. */
final readonly class ChannelDetails
{
    /**
     * @param  ?array{url: string, headers?: array<string, string>}  $config
     */
    public function __construct(
        public ?ChannelType $type = null,
        public ?string $name = null,
        public ?array $config = null,
        public ?bool $isActive = null,
    ) {}

    /**
     * Get the channel's attributes that were given.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return array_filter([
            'type' => $this->type,
            'name' => $this->name,
            'config' => $this->config,
            'is_active' => $this->isActive,
        ], fn (mixed $value): bool => $value !== null);
    }
}
