<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** A message to send into a conversation: text, and buttons where the service shows them. */
final readonly class OutgoingMessage
{
    /**
     * @param  list<Button>  $buttons
     */
    public function __construct(
        public string $text,
        public array $buttons = [],
        public ?string $deliveryId = null,
    ) {}

    /**
     * Get it as stored on the message log.
     *
     * @return array{text: string, buttons: list<array{id: string, label: string}>}
     */
    public function toArray(): array
    {
        return ['text' => $this->text, 'buttons' => array_map(fn (Button $button): array => ['id' => $button->id, 'label' => $button->label], $this->buttons)];
    }

    /**
     * Rebuild one from the message log; the log row's id lets a driver remember how far a send got.
     *
     * @param  array<mixed>  $stored
     */
    public static function fromArray(array $stored, ?string $deliveryId = null): self
    {
        $buttons = [];

        foreach (is_array($stored['buttons'] ?? null) ? $stored['buttons'] : [] as $button) {
            if (is_array($button) && is_string($button['id'] ?? null) && is_string($button['label'] ?? null)) {
                $buttons[] = new Button($button['id'], $button['label']);
            }
        }

        return new self(is_string($stored['text'] ?? null) ? $stored['text'] : '', $buttons, $deliveryId);
    }
}
