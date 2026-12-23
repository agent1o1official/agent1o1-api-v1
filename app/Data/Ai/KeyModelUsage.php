<?php

declare(strict_types=1);

namespace App\Data\Ai;

/** What one model did on an AI provider key. */
final readonly class KeyModelUsage
{
    public function __construct(
        public string $model,
        public string $displayName,
        public int $calls,
        public int $failedCalls,
        public int $inputTokens,
        public int $outputTokens,
    ) {}
}
