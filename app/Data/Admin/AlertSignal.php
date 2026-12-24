<?php

declare(strict_types=1);

namespace App\Data\Admin;

use App\Enums\Admin\AlertSeverity;

/** One problem an evaluator found right now; the fingerprint tells repeats of the same problem apart from new ones. */
final readonly class AlertSignal
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $fingerprint,
        public string $title,
        public array $context = [],
        public ?AlertSeverity $severity = null,
    ) {}
}
