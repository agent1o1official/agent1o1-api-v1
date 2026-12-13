<?php

declare(strict_types=1);

namespace App\Data\Workflows;

use App\Services\Integrations\Nodes\Cast;

/** A step's run settings, kept under _options in its settings so they never clash with the node's own fields. */
final readonly class StepOptions
{
    public function __construct(
        public int $maxAttempts = 1,
        public int $retryDelaySeconds = 0,
        public bool $continueOnError = false,
    ) {}

    /**
     * Read them from a step's settings.
     *
     * @param  array<string, mixed>  $config
     */
    public static function fromNodeConfig(array $config): self
    {
        $options = Cast::array($config['_options'] ?? []);

        return new self(
            maxAttempts: max(1, Cast::int($options['max_attempts'] ?? 1)),
            retryDelaySeconds: max(0, Cast::int($options['retry_delay_seconds'] ?? 0)),
            continueOnError: (bool) ($options['continue_on_error'] ?? false),
        );
    }
}
