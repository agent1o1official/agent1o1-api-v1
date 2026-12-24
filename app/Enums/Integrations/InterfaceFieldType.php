<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** The kinds of field a workflow's run form asks for. */
enum InterfaceFieldType: string
{
    case String = 'string';
    case Text = 'text';
    case Number = 'number';
    case Boolean = 'boolean';
    case Select = 'select';
    case Json = 'json';

    /**
     * Get the rules this type adds, before required or optional.
     *
     * @return list<string>
     */
    public function rules(): array
    {
        return match ($this) {
            self::String, self::Select => ['string', 'max:65535'],
            self::Text => ['string'],
            self::Number => ['numeric'],
            self::Boolean => ['boolean'],
            self::Json => ['array'],
        };
    }

    /** Convert a value to this type where it can; one that doesn't convert is passed on as given. */
    public function coerce(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($this) {
            self::Number => is_numeric($value) ? $value + 0 : $value,
            self::Boolean => is_bool($value) ? $value : (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value),
            self::Json => is_string($value) ? (json_decode($value, true) ?? $value) : $value,
            self::String, self::Text, self::Select => is_scalar($value) ? (string) $value : $value,
        };
    }
}
