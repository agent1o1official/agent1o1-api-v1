<?php

declare(strict_types=1);

namespace App\Services\Agents\Safety;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/** Check a rule's condition against a call's arguments, such as "to" outside the company's domain or an amount over a limit. */
final readonly class RuleConditions
{
    /** @var list<string> */
    public const array OPERATORS = ['eq', 'neq', 'in', 'not_in', 'contains', 'not_contains', 'gt', 'gte', 'lt', 'lte', 'domain_in', 'domain_not_in', 'count_gt', 'exists', 'missing'];

    /**
     * Determine whether a call meets the condition; a field it doesn't have meets only "missing".
     *
     * @param  array<string, mixed>  $condition
     * @param  array<string, mixed>  $arguments
     */
    public function matches(array $condition, array $arguments): bool
    {
        $field = Cast::string($condition['field'] ?? '');
        $actual = $field === '' ? null : data_get($arguments, $field);
        $expected = $condition['value'] ?? null;
        $operator = Cast::string($condition['op'] ?? 'eq');

        if ($operator === 'missing' || $actual === null) {
            return $operator === 'missing' && $actual === null;
        }

        return match ($operator) {
            'exists' => true,
            'eq' => $this->text($actual) === $this->text($expected),
            'neq' => $this->text($actual) !== $this->text($expected),
            'in' => in_array($this->text($actual), $this->items($expected), true),
            'not_in' => ! in_array($this->text($actual), $this->items($expected), true),
            'contains' => str_contains($this->text($actual), $this->text($expected)),
            'not_contains' => ! str_contains($this->text($actual), $this->text($expected)),
            'gt' => is_numeric($actual) && is_numeric($expected) && $actual > $expected,
            'gte' => is_numeric($actual) && is_numeric($expected) && $actual >= $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && $actual < $expected,
            'lte' => is_numeric($actual) && is_numeric($expected) && $actual <= $expected,
            'domain_in' => $this->domains($actual) !== [] && array_diff($this->domains($actual), $this->items($expected)) === [],
            'domain_not_in' => array_diff($this->domains($actual), $this->items($expected)) !== [],
            'count_gt' => is_numeric($expected) && count($this->items($actual)) > (int) $expected,
            default => false,
        };
    }

    /** Put a value into comparable text. */
    private function text(mixed $value): string
    {
        return mb_strtolower(trim(is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value)));
    }

    /**
     * Read a list, or text separated by commas or semicolons.
     *
     * @return list<string>
     */
    private function items(mixed $value): array
    {
        $items = is_array($value) ? $value : (preg_split('/[,;]/', $this->text($value)) ?: []);

        return array_values(array_filter(array_map($this->text(...), $items), fn (string $item): bool => $item !== ''));
    }

    /**
     * Get the domains of the addresses in a value.
     *
     * @return list<string>
     */
    private function domains(mixed $value): array
    {
        $addresses = array_filter($this->items($value), fn (string $address): bool => str_contains($address, '@'));

        return array_values(array_unique(array_map(fn (string $address): string => rtrim(Str::afterLast($address, '@'), '> '), $addresses)));
    }
}
