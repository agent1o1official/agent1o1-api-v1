<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\FlowLogic;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\ConditionEvaluator;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

/** Looks at one value and sends the run down the branch of the first matching case, or the default branch. */
#[AsNode(type: 'switch', category: 'flow-logic', icon: 'git-fork')]
final class SwitchNode implements DeclaresEffect, DeclaresOutputSchema, Node
{
    private const int MAX_CASES = 100;

    private const array MATCHES = [
        'equals' => 'Equals the case',
        'contains' => 'Contains the case',
        'starts_with' => 'Starts with the case',
        'ends_with' => 'Ends with the case',
        'in_list' => 'Is one of the case’s values (comma-separated)',
    ];

    /** Get the node's name. */
    public function name(): string
    {
        return 'Switch';
    }

    /** Describe the node. */
    public function description(): string
    {
        return 'Looks at one value and sends the run down the branch of the first matching case, or down the default branch.';
    }

    /** Choosing a branch changes nothing outside the app. */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the node's settings.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['value', 'cases'], 'properties' => [
            'value' => Field::text('Value to check', 'Usually {{ ... }} from an earlier step, e.g. {{ nodes.lead.country }}.', '{{ input.status }}'),
            'cases' => Field::keyValue('Cases', 'The value to match on the left and the branch it sends the run down on the right. Checked top to bottom; the first match wins. Give two cases the same branch to send both the same way.'),
            'match' => Field::select('Match', self::MATCHES, null, 'equals'),
            'default_branch' => Field::text('If nothing matches', 'The branch to take when no case matches.', 'default'),
            'ignore_case' => Field::advanced(Field::boolean('Ignore capital letters', null, true)),
        ]];
    }

    /**
     * Describe what later steps can read.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'result' => ['title' => 'Branch', 'description' => 'The branch chosen. Connect an edge to each branch name.'],
            'matched' => ['title' => 'Matched', 'description' => 'True when a case matched, false when the default branch was taken.'],
            'case' => ['title' => 'Case', 'description' => 'The case that matched, or empty when none did.'],
            'value' => ['title' => 'Value', 'description' => 'The value that was checked.'],
        ]];
    }

    /** Pick the first matching case's branch. */
    public function execute(NodeContext $context, array $config): array
    {
        $cases = $config['cases'] ?? [];
        $cases = is_string($cases) ? json_decode($cases, true) : $cases;

        if (! is_array($cases) || $cases === [] || array_is_list($cases)) {
            throw new InvalidArgumentException('Add at least one case: a value to match and the branch it leads to.');
        }

        if (count($cases) > self::MAX_CASES) {
            throw new InvalidArgumentException('A Switch can have at most '.self::MAX_CASES.' cases.');
        }

        $match = Cast::string($config['match'] ?? 'equals');

        if (! isset(self::MATCHES[$match])) {
            throw new InvalidArgumentException("Unsupported match [{$match}].");
        }

        $value = $config['value'] ?? null;
        $ignoreCase = (bool) ($config['ignore_case'] ?? true);
        $default = trim(Cast::string($config['default_branch'] ?? '')) ?: 'default';
        $actual = is_scalar($value) || $value === null ? $value : json_encode($value);

        foreach ($cases as $case => $branch) {
            $branch = trim(Cast::string($branch));
            $case = (string) $case;

            if ($branch === '') {
                throw new InvalidArgumentException("The case “{$case}” has no branch to lead to.");
            }

            if ($this->matches($actual, $case, $match, $ignoreCase)) {
                return ['result' => $branch, 'matched' => true, 'case' => $case, 'value' => $value];
            }
        }

        return ['result' => $default, 'matched' => false, 'case' => null, 'value' => $value];
    }

    /** Compare a value to a case, numbers as numbers. */
    private function matches(mixed $actual, string $case, string $match, bool $ignoreCase): bool
    {
        if ($match === 'equals' && is_numeric($actual) && is_numeric($case)) {
            return (float) $actual === (float) $case;
        }

        if ($ignoreCase && is_string($actual)) {
            $actual = mb_strtolower($actual);
            $case = mb_strtolower($case);
        }

        return ConditionEvaluator::matches($actual, $match, $case);
    }
}
