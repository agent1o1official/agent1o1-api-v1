<?php

declare(strict_types=1);

namespace App\Services\Workflows\Templates;

use App\Exceptions\Workflows\InvalidNodeInput;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Templates\SafePattern;
use App\Services\Workflows\Validation\ConfigSchemaValidator;

/**
 * Give each templated field the type its node declares, then check the result.
 *
 * A field wired to an earlier step takes whatever type that step gave: a
 * number field wired to text gets "42". This converts it, drops one that
 * resolved to nothing so the node's default applies, and fails clearly
 * instead of handing the node the wrong type. Literal settings were already
 * checked when saved.
 */
final readonly class ResolvedConfigCaster
{
    public function __construct(private ConfigSchemaValidator $validator) {}

    /**
     * Convert and check the resolved settings.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $raw  the settings before templating
     * @param  array<string, mixed>  $resolved  the same settings after
     *
     * @return array<string, mixed>
     *
     * @throws InvalidNodeInput
     */
    public function cast(array $schema, array $raw, array $resolved): array
    {
        $config = Cast::array($this->castValue($schema, $raw, $resolved));
        $issues = $this->validator->issues($schema, $config, allowTemplates: false);

        if ($issues !== []) {
            throw new InvalidNodeInput(array_column($issues, 'message'));
        }

        return $config;
    }

    /**
     * Convert a value where it was a whole template, walking objects and lists.
     *
     * @param  array<string, mixed>  $schema
     */
    private function castValue(array $schema, mixed $raw, mixed $resolved): mixed
    {
        if ($this->isWholeTemplate($raw)) {
            return $this->convert($schema, $resolved);
        }

        $type = $schema['type'] ?? null;

        if ($type === 'object' && is_array($resolved) && is_array($raw) && is_array($schema['properties'] ?? null)) {
            foreach ($schema['properties'] as $field => $fieldSchema) {
                if (! array_key_exists($field, $resolved)) {
                    continue;
                }

                $value = $this->castValue(Cast::array($fieldSchema), $raw[$field] ?? null, $resolved[$field]);

                if ($value === null && $this->isWholeTemplate($raw[$field] ?? null)) {
                    unset($resolved[$field]);
                } else {
                    $resolved[$field] = $value;
                }
            }

            return $resolved;
        }

        if ($type === 'array' && is_array($schema['items'] ?? null) && is_array($resolved) && array_is_list($resolved) && is_array($raw)) {
            $items = Cast::array($schema['items']);

            return array_map(fn (mixed $item, int $index): mixed => $this->castValue($items, $raw[$index] ?? null, $item), $resolved, array_keys($resolved));
        }

        return $resolved;
    }

    /**
     * Convert a value to the declared type where it can; what can't is left for the check to report.
     *
     * @param  array<string, mixed>  $schema
     */
    private function convert(array $schema, mixed $value): mixed
    {
        $type = $schema['type'] ?? null;

        if ($value === null || ($value === '' && $type !== 'string')) {
            return null;
        }

        return match ($type) {
            'string' => match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                is_int($value), is_float($value) => (string) $value,
                is_array($value) => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                default => $value,
            },
            'integer' => $this->toInteger($value),
            'number' => is_numeric($value) ? $value + 0 : $value,
            'boolean' => $this->toBoolean($value),
            'array' => $this->toList($schema, $value),
            'object' => is_string($value) && is_array($decoded = json_decode($value, true)) ? $decoded : $value,
            default => $value,
        };
    }

    /** Convert a whole number written as text or a float. */
    private function toInteger(mixed $value): mixed
    {
        return match (true) {
            is_float($value) && floor($value) === $value => (int) $value,
            is_string($value) && preg_match('/^\s*-?\d+(\.0+)?\s*$/', $value) === 1 => (int) $value,
            default => $value,
        };
    }

    /** Convert the words people use for on and off. */
    private function toBoolean(mixed $value): mixed
    {
        if ($value === 1 || $value === 0) {
            return $value === 1;
        }

        if (! is_string($value)) {
            return $value;
        }

        return match (strtolower(trim($value))) {
            'true', '1', 'yes', 'on' => true,
            'false', '0', 'no', 'off' => false,
            default => $value,
        };
    }

    /**
     * Convert a value to a list: JSON text is decoded, a single value is wrapped, each item converted.
     *
     * @param  array<string, mixed>  $schema
     */
    private function toList(array $schema, mixed $value): mixed
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) && array_is_list($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return [$value];
        }

        if (! array_is_list($value) || ! is_array($schema['items'] ?? null)) {
            return $value;
        }

        $items = Cast::array($schema['items']);

        return array_map(fn (mixed $item): mixed => $this->convert($items, $item), $value);
    }

    /** Determine whether a value is exactly one template. */
    private function isWholeTemplate(mixed $value): bool
    {
        return is_string($value) && preg_match(SafePattern::WHOLE, $value) === 1;
    }
}
