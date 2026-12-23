<?php

declare(strict_types=1);

namespace App\Data\Artifacts;

/** The agent a file came from, and the chat with it when the viewer can open that chat. */
final readonly class FileChat
{
    /** Create a new data object instance. */
    public function __construct(
        public string $agentId,
        public string $agentName,
        public ?string $agentIcon = null,
        public ?string $agentColor = null,
        public ?string $chatId = null,
        public ?string $chatTitle = null,
    ) {}
}
