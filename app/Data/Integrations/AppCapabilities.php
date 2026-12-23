<?php

declare(strict_types=1);

namespace App\Data\Integrations;

/** What an app offers, and any problem an admin reported with it. */
final readonly class AppCapabilities
{
    /**
     * @param  list<AppCapability>  $triggers
     * @param  list<AppCapability>  $actions
     */
    public function __construct(
        public array $triggers,
        public array $actions,
        public string $status,
        public ?string $statusNote = null,
    ) {}
}
