<?php

declare(strict_types=1);

namespace App\Services\Realtime;

/**
 * Keep a broadcast under Reverb's 10 KB publish limit.
 *
 * The publish body carries the payload JSON-encoded a second time, so it is
 * kept to MAX_BYTES; when it is over, the longest string in it is halved
 * until it fits, so one long value never gets the whole event refused.
 */
final class PayloadSize
{
    public const int MAX_BYTES = 8000;

    private const string ELLIPSIS = '…';

    /**
     * Shrink a payload until it fits.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return array<string, mixed>
     */
    public static function fit(array $payload, int $maxBytes = self::MAX_BYTES): array
    {
        for ($attempt = 0; $attempt < 64 && self::of($payload) > $maxBytes; $attempt++) {
            $longest = self::longest($payload);

            if ($longest === null || $longest['length'] <= 2) {
                break;
            }

            /** @var array<string, mixed> $payload */
            $payload = self::cut($payload, $longest['path'], intdiv($longest['length'], 2));
        }

        return $payload;
    }

    /**
     * Get the bytes a payload takes JSON-encoded.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function of(array $payload): int
    {
        return strlen((string) json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * Find the path to the longest string and its length in characters.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<array-key>  $prefix
     *
     * @return ?array{path: list<array-key>, length: int}
     */
    private static function longest(array $values, array $prefix = []): ?array
    {
        $longest = null;

        foreach ($values as $key => $value) {
            $candidate = match (true) {
                is_string($value) => ['path' => [...$prefix, $key], 'length' => mb_strlen($value)],
                is_array($value) => self::longest($value, [...$prefix, $key]),
                default => null,
            };

            if ($candidate !== null && ($longest === null || $candidate['length'] > $longest['length'])) {
                $longest = $candidate;
            }
        }

        return $longest;
    }

    /**
     * Cut the string at a path to a length, marking that it was cut.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<array-key>  $path
     *
     * @return array<array-key, mixed>
     */
    private static function cut(array $values, array $path, int $length): array
    {
        $key = array_shift($path);

        if ($key === null) {
            return $values;
        }

        $value = $values[$key] ?? null;
        $values[$key] = match (true) {
            $path === [] && is_string($value) => mb_substr($value, 0, max(1, $length - 1)).self::ELLIPSIS,
            is_array($value) => self::cut($value, $path, $length),
            default => $value,
        };

        return $values;
    }
}
