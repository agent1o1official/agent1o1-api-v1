<?php

declare(strict_types=1);

namespace App\Services\Workflows\Diagnostics;

use App\Services\Integrations\Nodes\Cast;

/**
 * Work out a step's output shape from outputs it really produced, keeping types and never values.
 *
 * The shape is shown to the builder and simulated in dry runs, and neither
 * should carry an earlier run's customer data into a prompt.
 *
 * @phpstan-type FieldShape array{type: string, properties?: array<string, mixed>, items?: array<string, mixed>}
 */
final readonly class OutputSchemaInferrer
{
    private const int MAX_DEPTH = 4;

    private const int MAX_FIELDS = 50;

    /**
     * Describe the fields the samples share.
     *
     * @param  list<mixed>  $samples
     *
     * @return array<string, FieldShape>
     */
    public function infer(array $samples): array
    {
        $objects = [];

        foreach ($samples as $sample) {
            if (is_array($sample) && ! array_is_list($sample)) {
                $objects[] = $sample;
            }
        }

        return $this->describeObjects($objects, 1);
    }

    /**
     * Build a stand-in output of the shape, with a neutral value per type.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return array<string, mixed>
     */
    public function placeholder(array $schema): array
    {
        return array_map(fn (mixed $field): mixed => $this->placeholderFor(Cast::array($field)), $schema);
    }

    /**
     * Describe each field across the objects.
     *
     * @param  list<array<mixed>>  $objects
     *
     * @return array<string, FieldShape>
     */
    private function describeObjects(array $objects, int $depth): array
    {
        $values = [];

        foreach ($objects as $object) {
            foreach ($object as $field => $value) {
                $field = (string) $field;

                if (count($values) < self::MAX_FIELDS || isset($values[$field])) {
                    $values[$field][] = $value;
                }
            }
        }

        return array_map(fn (array $fieldValues): array => $this->describeValues($fieldValues, $depth), $values);
    }

    /**
     * Describe one field from every value it took, by its most common type.
     *
     * @param  list<mixed>  $values
     *
     * @return FieldShape
     */
    private function describeValues(array $values, int $depth): array
    {
        $types = array_count_values(array_map($this->typeOf(...), $values));
        unset($types['null']);
        arsort($types);

        $type = (string) (array_key_first($types) ?? 'null');
        $entry = ['type' => $type];

        if ($depth >= self::MAX_DEPTH) {
            return $entry;
        }

        $same = array_values(array_filter($values, fn (mixed $value): bool => $this->typeOf($value) === $type));

        if ($type === 'object') {
            $entry['properties'] = $this->describeObjects(array_map(Cast::array(...), $same), $depth + 1);
        }

        if ($type === 'array') {
            $items = array_merge(...array_map(fn (mixed $value): array => array_values(Cast::array($value)), $same));

            if ($items !== []) {
                $entry['items'] = $this->describeValues($items, $depth + 1);
            }
        }

        return $entry;
    }

    /** Name a value's type. */
    private function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_array($value) && array_is_list($value) => 'array',
            is_array($value) => 'object',
            default => 'string',
        };
    }

    /**
     * Get the stand-in value for a field.
     *
     * @param  array<string, mixed>  $field
     */
    private function placeholderFor(array $field): mixed
    {
        return match ($field['type'] ?? 'null') {
            'object' => $this->placeholder(Cast::array($field['properties'] ?? [])),
            'array' => is_array($field['items'] ?? null) ? [$this->placeholderFor(Cast::array($field['items']))] : [],
            'boolean' => false,
            'integer' => 0,
            'number' => 0.0,
            'string' => '<string>',
            default => null,
        };
    }
}
