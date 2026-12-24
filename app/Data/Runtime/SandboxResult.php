<?php

declare(strict_types=1);

namespace App\Data\Runtime;

/** What a code run printed and returned. */
final readonly class SandboxResult
{
    /**
     * @param  list<string>  $results
     */
    public function __construct(
        public string $stdout,
        public string $stderr,
        public array $results,
        public ?string $error,
        public int $seconds,
    ) {}
}
