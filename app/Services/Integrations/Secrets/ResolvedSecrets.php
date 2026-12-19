<?php

declare(strict_types=1);

namespace App\Services\Integrations\Secrets;

use App\Exceptions\Integrations\MissingSecret;

/** The secrets one step's settings reference: their values, which are sensitive, and which are missing. */
final readonly class ResolvedSecrets
{
    /**
     * @param  array<string, string>  $values  plaintext by key
     * @param  list<string>  $sensitiveKeys  the keys stored as secret
     * @param  list<string>  $missing  keys referenced that the workspace doesn't have
     */
    public function __construct(
        public array $values = [],
        public array $sensitiveKeys = [],
        public array $missing = [],
    ) {}

    /**
     * Stop here if a referenced secret is missing.
     *
     * @throws MissingSecret
     */
    public function assertComplete(): void
    {
        if ($this->missing !== []) {
            throw new MissingSecret($this->missing);
        }
    }

    /**
     * Get the part of the template data they add; secrets and vars name the same store.
     *
     * @return array{secrets: array<string, string>, vars: array<string, string>}
     */
    public function context(): array
    {
        return ['secrets' => $this->values, 'vars' => $this->values];
    }

    /**
     * Get the values that must not survive into an output or error, leaving out ones too short to scrub safely.
     *
     * @return list<string>
     */
    public function sensitiveValues(): array
    {
        $values = [];

        foreach ($this->sensitiveKeys as $key) {
            $value = $this->values[$key] ?? '';

            if (mb_strlen($value) >= 4) {
                $values[] = $value;
            }
        }

        return $values;
    }
}
