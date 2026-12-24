<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** A push notification: what it says, and where tapping it opens. */
final readonly class PushMessage
{
    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        public string $title,
        public ?string $body = null,
        public ?string $link = null,
        public array $data = [],
    ) {}

    /**
     * Get the data sent with it, the link included.
     *
     * @return array<string, string>
     */
    public function payload(): array
    {
        return array_filter([...$this->data, 'link' => $this->link], fn (?string $value): bool => $value !== null);
    }
}
