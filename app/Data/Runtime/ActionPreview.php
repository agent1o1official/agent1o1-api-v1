<?php

declare(strict_types=1);

namespace App\Data\Runtime;

/** What a person deciding on a tool call is shown: what it does, where it goes, and what it sends. */
final readonly class ActionPreview
{
    /**
     * @param  list<string>  $recipients
     * @param  ?array<string, mixed>  $form  questions to answer when approving
     */
    public function __construct(
        public string $title,
        public ?string $summary = null,
        public ?string $destination = null,
        public array $recipients = [],
        public ?string $contentPreview = null,
        public ?array $form = null,
    ) {}
}
