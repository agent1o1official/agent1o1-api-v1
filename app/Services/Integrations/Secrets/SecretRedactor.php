<?php

declare(strict_types=1);

namespace App\Services\Integrations\Secrets;

/** Scrub secret values out of an output or a message, as written and URL-encoded. */
final readonly class SecretRedactor
{
    public const string PLACEHOLDER = '[redacted]';

    /**
     * Scrub every string in a value.
     *
     * @param  list<string>  $values
     */
    public function redact(mixed $subject, array $values): mixed
    {
        if ($values === []) {
            return $subject;
        }

        if (is_array($subject)) {
            return array_map(fn (mixed $item): mixed => $this->redact($item, $values), $subject);
        }

        return is_string($subject) ? $this->redactString($subject, $values) : $subject;
    }

    /**
     * Scrub one string.
     *
     * @param  list<string>  $values
     */
    public function redactString(string $subject, array $values): string
    {
        return $values === [] ? $subject : str_ireplace($this->forms($values), self::PLACEHOLDER, $subject);
    }

    /**
     * Get each value as written and URL-encoded both ways, longest first so a longer form is never half-replaced.
     *
     * @param  list<string>  $values
     *
     * @return list<string>
     */
    private function forms(array $values): array
    {
        $forms = [];

        foreach ($values as $value) {
            $forms[] = $value;
            $forms[] = rawurlencode($value);
            $forms[] = urlencode($value);
        }

        $forms = array_values(array_unique($forms));
        usort($forms, fn (string $first, string $second): int => mb_strlen($second) <=> mb_strlen($first));

        return $forms;
    }
}
