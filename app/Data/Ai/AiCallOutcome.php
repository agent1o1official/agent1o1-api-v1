<?php

declare(strict_types=1);

namespace App\Data\Ai;

/**
 * What an AI call returned, the tokens it used and the credits it was charged.
 *
 * @template-covariant TResult
 */
final readonly class AiCallOutcome
{
    /**
     * @param  TResult  $result
     */
    public function __construct(
        public mixed $result,
        public TokenUsage $usage,
        public int $credits,
        public string $callId,
        public bool $servedByOwnKey = false,
        public ?string $provider = null,
        public ?string $model = null,
    ) {}
}
