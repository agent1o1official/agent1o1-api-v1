<?php

declare(strict_types=1);

namespace App\Data\Ai;

/** The result of checking an AI provider key: it works, the provider refused it, or it couldn't be checked yet. */
final readonly class KeyCheck
{
    public function __construct(
        public bool $ok,
        public bool $rejected,
        public string $message,
    ) {}
}
