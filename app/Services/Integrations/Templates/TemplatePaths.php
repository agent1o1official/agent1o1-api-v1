<?php

declare(strict_types=1);

namespace App\Services\Integrations\Templates;

/** Read the template expressions in settings, in plain dot form: nodes.a[0].field becomes nodes.a.0.field. */
final class TemplatePaths
{
    /** Turn [n] indexes into dot segments. */
    public static function normalize(string $path): string
    {
        $dotted = preg_replace('/\[(\d+)\]/', '.$1', trim($path)) ?? $path;

        return trim(preg_replace('/\.+/', '.', $dotted) ?? $dotted, '.');
    }

    /**
     * Get every expression referenced anywhere in a value.
     *
     * @return list<string>
     */
    public static function referencedIn(mixed $value): array
    {
        if (is_array($value)) {
            $paths = [];

            foreach ($value as $item) {
                array_push($paths, ...self::referencedIn($item));
            }

            return array_values(array_unique($paths));
        }

        if (! is_string($value) || ! str_contains($value, '{{')) {
            return [];
        }

        preg_match_all(SafePattern::EMBEDDED, $value, $matches);

        return array_values(array_unique(array_map(self::normalize(...), array_filter($matches[1]))));
    }
}
