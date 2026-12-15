<?php

declare(strict_types=1);

namespace App\Rules\Agents;

use App\Services\Agents\Safety\RuleConditions;
use Illuminate\Validation\Rule;

/** The checks on the conditions of a tool's own rule and of a workspace's guardrails. */
final class ActionRuleConditions
{
    /** @var list<string> */
    public const array OUTCOMES = ['allow', 'ask', 'deny'];

    /**
     * Get the rules for a list of conditions at a path.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(string $path, bool $withOutcome): array
    {
        return [
            $path => ['sometimes', 'nullable', 'array', 'max:20'],
            "{$path}.*.field" => ['required', 'string', 'max:255'],
            "{$path}.*.op" => ['required', Rule::in(RuleConditions::OPERATORS)],
            "{$path}.*.value" => ['nullable'],
            ...($withOutcome ? ["{$path}.*.then" => ['required', Rule::in(self::OUTCOMES)]] : []),
        ];
    }
}
