<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

/**
 * How much of a model's context window a session's history may fill, by estimate.
 *
 * A message count alone can't keep a request inside the window, so history
 * gets a share of it, less what every request carries (instructions, tool
 * definitions, room for the reply). Estimates err on the high side.
 */
final class ContextBudget
{
    /** Get the tokens history may use. */
    public static function historyTokens(?int $windowTokens, string $instructions, int $toolCount): int
    {
        $window = $windowTokens !== null && $windowTokens > 0 ? $windowTokens : config()->integer('runtime.context.default_window_tokens');
        $budget = (int) floor($window * config()->float('runtime.context.history_share'))
            - self::estimate($instructions)
            - $toolCount * config()->integer('runtime.context.tokens_per_tool')
            - config()->integer('runtime.context.output_tokens');

        return max(config()->integer('runtime.context.min_history_tokens'), $budget);
    }

    /** Estimate the tokens of a text. */
    public static function estimate(string $text): int
    {
        return (int) ceil(mb_strlen($text) / max(1, config()->integer('runtime.context.chars_per_token')));
    }
}
