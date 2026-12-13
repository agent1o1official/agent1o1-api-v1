<?php

declare(strict_types=1);

namespace App\Services\Workflows\Validation;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Templates\SafePattern;

/**
 * Check a step's settings against its node's schema: the object, array, string, integer, boolean, required and enum shapes nodes use.
 *
 * A value that is exactly one template is accepted for any type, since its
 * real value only exists at run time. A draft may leave required fields
 * empty; publishing and running may not.
 *
 * @phpstan-type Issue array{field: ?string, message: string, detail: string}
 */
final readonly class ConfigSchemaValidator
{
    /**
     * Get the problems, each naming its top-level field with a message in the field's own title.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $config
     *
     * @return list<Issue>
     */
    public function issues(array $schema, array $config, bool $allowTemplates = true, bool $requireFields = true): array
    {
        return $this->validateValue($schema, $config, '', null, null, $allowTemplates, $requireFields);
    }

    /**
     * Check one value against its schema.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return list<Issue>
     */
    private function validateValue(array $schema, mixed $value, string $path, ?string $field, ?string $title, bool $allowTemplates, bool $requireFields): array
    {
        if ($allowTemplates && is_string($value) && preg_match(SafePattern::WHOLE, $value) === 1) {
            return [];
        }

        return match ($schema['type'] ?? null) {
            'object' => $this->validateObject($schema, $value, $path, $field, $title, $allowTemplates, $requireFields),
            'array' => $this->validateArray($schema, $value, $path, $field, $title, $allowTemplates, $requireFields),
            'string' => $this->validateScalar($schema, $value, $path, $field, $title, is_string($value), 'a string', 'text'),
            'integer' => $this->validateScalar($schema, $value, $path, $field, $title, is_int($value), 'an integer', 'a whole number'),
            'boolean' => $this->validateScalar($schema, $value, $path, $field, $title, is_bool($value), 'a boolean', 'on or off'),
            default => $this->validateEnum($schema, $value, $path, $field, $title),
        };
    }

    /**
     * Check an object's required fields and each field present; a null field counts as unset.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return list<Issue>
     */
    private function validateObject(array $schema, mixed $value, string $path, ?string $field, ?string $title, bool $allowTemplates, bool $requireFields): array
    {
        if (! is_array($value)) {
            return [$this->issue($field, $path, $title, 'must be an object.', 'must be a set of fields.')];
        }

        $required = Cast::strings($schema['required'] ?? []);
        $issues = [];

        foreach ($requireFields ? $required : [] as $key) {
            if (! array_key_exists($key, $value) || $this->isBlank($value[$key])) {
                $issues[] = $this->issue($field ?? $key, $this->child($path, $key), $this->titleOf($schema, $key, $title), 'is required.', 'is required.');
            }
        }

        foreach (Cast::array($schema['properties'] ?? []) as $key => $fieldSchema) {
            $present = array_key_exists($key, $value) && $value[$key] !== null;
            $reportedMissing = $requireFields && in_array($key, $required, true) && $present && $this->isBlank($value[$key]);

            if ($present && ! $reportedMissing && is_array($fieldSchema)) {
                $issues = [...$issues, ...$this->validateValue(Cast::array($fieldSchema), $value[$key], $this->child($path, $key), $field ?? $key, $this->titleOf($schema, $key, $title), $allowTemplates, $requireFields)];
            }
        }

        return $issues;
    }

    /**
     * Check a list and each of its items.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return list<Issue>
     */
    private function validateArray(array $schema, mixed $value, string $path, ?string $field, ?string $title, bool $allowTemplates, bool $requireFields): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return [$this->issue($field, $path, $title, 'must be an array.', 'must be a list.')];
        }

        if (! is_array($schema['items'] ?? null)) {
            return [];
        }

        $issues = [];

        foreach ($value as $index => $item) {
            $itemTitle = $title !== null ? "{$title} (item ".($index + 1).')' : null;
            $issues = [...$issues, ...$this->validateValue(Cast::array($schema['items']), $item, "{$path}[{$index}]", $field, $itemTitle, $allowTemplates, $requireFields)];
        }

        return $issues;
    }

    /**
     * Check a plain value's type, then its allowed choices.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return list<Issue>
     */
    private function validateScalar(array $schema, mixed $value, string $path, ?string $field, ?string $title, bool $matches, string $expected, string $friendly): array
    {
        if (! $matches) {
            return [$this->issue($field, $path, $title, "must be {$expected}.", "must be {$friendly}.")];
        }

        return $this->validateEnum($schema, $value, $path, $field, $title);
    }

    /**
     * Check a value is one of the allowed choices.
     *
     * @param  array<string, mixed>  $schema
     *
     * @return list<Issue>
     */
    private function validateEnum(array $schema, mixed $value, string $path, ?string $field, ?string $title): array
    {
        if (is_array($schema['enum'] ?? null) && ! in_array($value, $schema['enum'], true)) {
            $choices = implode(', ', Cast::strings($schema['enum']));

            return [$this->issue($field, $path, $title, "must be one of: {$choices}.", "must be one of: {$choices}.")];
        }

        return [];
    }

    /**
     * Word a problem both ways.
     *
     * @return Issue
     */
    private function issue(?string $field, string $path, ?string $title, string $detail, string $friendly): array
    {
        return ['field' => $field, 'message' => ($title ?? $this->label($path)).' '.$friendly, 'detail' => $this->label($path).' '.$detail];
    }

    /** Determine whether a value is nothing or blank text; an empty list or set is a real value. */
    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * Get a field's title, under its parent's.
     *
     * @param  array<string, mixed>  $schema
     */
    private function titleOf(array $schema, string $key, ?string $parentTitle): string
    {
        $own = Cast::string(data_get($schema, "properties.{$key}.title")) ?: ucfirst(str_replace('_', ' ', $key));

        return $parentTitle !== null ? "{$parentTitle} → {$own}" : $own;
    }

    /** Join a path and a field. */
    private function child(string $path, string $field): string
    {
        return $path === '' ? $field : "{$path}.{$field}";
    }

    /** Name a path for the technical wording. */
    private function label(string $path): string
    {
        return $path === '' ? 'config' : "config.{$path}";
    }
}
