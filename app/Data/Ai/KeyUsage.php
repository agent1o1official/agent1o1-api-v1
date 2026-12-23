<?php

declare(strict_types=1);

namespace App\Data\Ai;

use Carbon\CarbonImmutable;

/** What an AI provider key was used for over the last days, by model, and why it last failed. */
final readonly class KeyUsage
{
    /**
     * @param  list<KeyModelUsage>  $models
     */
    public function __construct(
        public int $days,
        public array $models,
        public ?CarbonImmutable $lastFailedAt = null,
        public ?string $lastFailure = null,
    ) {}

    /** Get how many calls it made. */
    public function calls(): int
    {
        return array_sum(array_column($this->models, 'calls'));
    }

    /** Get how many of them failed. */
    public function failedCalls(): int
    {
        return array_sum(array_column($this->models, 'failedCalls'));
    }

    /** Get the tokens it read. */
    public function inputTokens(): int
    {
        return array_sum(array_column($this->models, 'inputTokens'));
    }

    /** Get the tokens it wrote. */
    public function outputTokens(): int
    {
        return array_sum(array_column($this->models, 'outputTokens'));
    }
}
