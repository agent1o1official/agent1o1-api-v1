<?php

declare(strict_types=1);

namespace App\Data\Ai;

use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\Usage;

/**
 * The tokens a model call used. Input includes cached tokens, and output includes reasoning tokens.
 */
final readonly class TokenUsage
{
    public function __construct(
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadInputTokens = 0,
        public int $cacheWriteInputTokens = 0,
        public int $reasoningTokens = 0,
    ) {}

    /**
     * Read the token counts from a usage record.
     *
     * @param  array<string, mixed>  $usage
     */
    public static function fromArray(array $usage): self
    {
        $count = fn (string $key): int => is_numeric($usage[$key] ?? null) ? max(0, (int) $usage[$key]) : 0;

        return new self($count('input_tokens'), $count('output_tokens'), $count('cache_read_input_tokens'), $count('cache_write_input_tokens'), $count('reasoning_tokens'));
    }

    /** Read the token counts Laravel AI reports for a response; only text calls report cache and reasoning tokens. */
    public static function fromSdk(Usage $usage): self
    {
        return $usage instanceof TextUsage
            ? new self($usage->inputTokens, $usage->outputTokens, $usage->cacheReadInputTokens ?? 0, $usage->cacheWriteInputTokens ?? 0, $usage->reasoningTokens ?? 0)
            : new self($usage->inputTokens, $usage->outputTokens);
    }

    /** Get the input tokens billed at the full input price. */
    public function uncachedInputTokens(): int
    {
        return max(0, $this->inputTokens - $this->cacheReadInputTokens - $this->cacheWriteInputTokens);
    }

    /** Get the output tokens shown to the reader, without reasoning. */
    public function visibleOutputTokens(): int
    {
        return max(0, $this->outputTokens - $this->reasoningTokens);
    }

    /** Get every token, in and out. */
    public function totalTokens(): int
    {
        return $this->inputTokens + $this->outputTokens;
    }

    /** Add another call's tokens. */
    public function add(self $other): self
    {
        return new self(
            $this->inputTokens + $other->inputTokens,
            $this->outputTokens + $other->outputTokens,
            $this->cacheReadInputTokens + $other->cacheReadInputTokens,
            $this->cacheWriteInputTokens + $other->cacheWriteInputTokens,
            $this->reasoningTokens + $other->reasoningTokens,
        );
    }

    /**
     * Get the counts as a usage record stores them.
     *
     * @return array{input_tokens: int, output_tokens: int, cache_read_input_tokens: int, cache_write_input_tokens: int, reasoning_tokens: int}
     */
    public function toArray(): array
    {
        return [
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'cache_read_input_tokens' => $this->cacheReadInputTokens,
            'cache_write_input_tokens' => $this->cacheWriteInputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
