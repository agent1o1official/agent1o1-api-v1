<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes;

use Stringable;

/**
 * Read values from settings and API answers, whose types are never certain, as the type a node needs.
 *
 * A value of the wrong kind reads as empty, never as "Array" or an error.
 */
final class Cast
{
    /** Read a value as text. */
    public static function string(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? '1' : '',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            default => '',
        };
    }

    /** Read a value as a whole number. */
    public static function int(mixed $value): int
    {
        return is_numeric($value) || is_bool($value) ? (int) $value : 0;
    }

    /** Read a value as a number. */
    public static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * Read a value as a keyed array.
     *
     * @return array<string, mixed>
     */
    public static function array(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $array = [];

        foreach ($value as $key => $item) {
            $array[(string) $key] = $item;
        }

        return $array;
    }

    /**
     * Read a value as a list of keyed arrays, such as the records in an API answer; anything else in it is dropped.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(mixed $value): array
    {
        $rows = [];

        foreach (is_array($value) ? $value : [] as $row) {
            if (is_array($row)) {
                $rows[] = self::array($row);
            }
        }

        return $rows;
    }

    /**
     * Read a value as a list of text values; anything that isn't text or a number is dropped.
     *
     * @return list<string>
     */
    public static function strings(mixed $value): array
    {
        $strings = [];

        foreach (is_array($value) ? $value : [] as $item) {
            if (is_scalar($item)) {
                $strings[] = (string) $item;
            }
        }

        return $strings;
    }
}
