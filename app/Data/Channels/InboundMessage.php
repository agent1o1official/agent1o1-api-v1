<?php

declare(strict_types=1);

namespace App\Data\Channels;

/**
 * One message a driver read from a provider's webhook: who sent it, in which thread, and what it says or which button it pressed.
 */
final readonly class InboundMessage
{
    /**
     * @param  array<string, mixed>  $context  what the driver needs to answer in place (chat id, thread ts...)
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $attachments  artifact ids
     * @param  list<ChannelFile>  $files  files still with the service
     */
    public function __construct(
        public string $eventId,
        public string $externalUserId,
        public string $threadKey,
        public string $text,
        public ?string $displayName = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $buttonId = null,
        public ?string $externalMessageId = null,
        public array $context = [],
        public array $raw = [],
        public array $attachments = [],
        public array $files = [],
    ) {}

    /**
     * Get it with its files as given.
     *
     * @param  list<ChannelFile>  $files
     */
    public function withFiles(array $files): self
    {
        return new self($this->eventId, $this->externalUserId, $this->threadKey, $this->text, $this->displayName, $this->email, $this->phone, $this->buttonId, $this->externalMessageId, $this->context, $this->raw, $this->attachments, $files);
    }
}
