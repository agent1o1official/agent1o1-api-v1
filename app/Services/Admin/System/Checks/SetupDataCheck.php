<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Enums\Admin\SetupDatasetState;
use App\Services\Admin\Setup\SetupRegistry;
use App\Services\Admin\Setup\SetupSyncer;

/** Check the setup data is in step with the code: down when a dataset is missing or failed, degraded when one is only out of date. */
final readonly class SetupDataCheck implements HealthCheck
{
    /** Create a new check. */
    public function __construct(private SetupRegistry $registry, private SetupSyncer $syncer) {}

    /** Get the check's name. */
    public function name(): string
    {
        return 'setup_data';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $states = array_map($this->syncer->inspect(...), $this->registry->all());
        $broken = array_keys(array_filter($states, fn (SetupDatasetState $state): bool => ! in_array($state, [SetupDatasetState::InSync, SetupDatasetState::OutOfDate], true)));
        $stale = array_keys(array_filter($states, fn (SetupDatasetState $state): bool => $state === SetupDatasetState::OutOfDate));
        $details = array_map(fn (SetupDatasetState $state): string => $state->value, $states);

        return match (true) {
            $broken !== [] => ['status' => self::DOWN, 'message' => 'The setup data is missing or failed for: '.implode(', ', $broken).'. Run php artisan setup:catalog:sync.', 'details' => $details],
            $stale !== [] => ['status' => self::DEGRADED, 'message' => 'The setup data is out of date for: '.implode(', ', $stale).'. Run php artisan setup:catalog:sync.', 'details' => $details],
            default => ['status' => self::HEALTHY, 'message' => 'All '.count($states).' setup datasets are in step with the code.', 'details' => $details],
        };
    }
}
