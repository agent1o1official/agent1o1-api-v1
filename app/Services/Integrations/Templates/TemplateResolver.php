<?php

declare(strict_types=1);

namespace App\Services\Integrations\Templates;

use Illuminate\Support\Arr;

/**
 * Fill a step's settings from the run's data before the step sees them.
 *
 * A value that is exactly one expression takes the raw value, of any type;
 * expressions inside text are replaced by their text. A path that resolves to
 * nothing gives null, and text without braces is left alone.
 */
final readonly class TemplateResolver
{
    /**
     * Resolve every expression in a value.
     *
     * @param  array<string, mixed>  $context
     */
    public function resolve(mixed $value, array $context): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->resolve($item, $context), $value);
        }

        if (! is_string($value) || ! str_contains($value, '{{')) {
            return $value;
        }

        if (preg_match(SafePattern::WHOLE, $value, $matches) === 1) {
            return Arr::get($context, TemplatePaths::normalize($matches[1]));
        }

        return preg_replace_callback(SafePattern::EMBEDDED, fn (array $matches): string => $this->stringify(Arr::get($context, TemplatePaths::normalize($matches[1]))), $value);
    }

    /** Turn a resolved value into text. */
    private function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_array($value) => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
