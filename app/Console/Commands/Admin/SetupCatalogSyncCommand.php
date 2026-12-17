<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Data\Admin\SetupSyncResult;
use App\Enums\Admin\SetupSyncStatus;
use App\Services\Admin\Setup\SetupSyncer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

/** Bring the setup data (plans, apps, models, templates and the rest) up to date with the code; safe to run on every deploy. */
#[Signature('setup:catalog:sync
    {--only=* : Sync just these datasets, and what they depend on}
    {--force : Apply even datasets that look up to date}
    {--dry-run : Show what would be applied, writing nothing}')]
#[Description('Bring the setup data (plans, apps, models, templates) up to date with the code')]
final class SetupCatalogSyncCommand extends Command
{
    /** Execute the console command. */
    public function handle(SetupSyncer $syncer): int
    {
        $only = array_values(array_filter(array_map(trim(...), explode(',', implode(',', (array) $this->option('only'))))));

        try {
            $results = $syncer->sync($only, (bool) $this->option('force'), (bool) $this->option('dry-run'));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Dataset', 'Result', 'Rows', 'Note'], array_map(fn (SetupSyncResult $result): array => [
            $result->dataset,
            $result->status->value,
            $result->rowsBefore === $result->rowsAfter ? (string) $result->rowsAfter : "{$result->rowsBefore} → {$result->rowsAfter}",
            $result->message ?? '',
        ], $results));

        $failed = array_filter($results, fn (SetupSyncResult $result): bool => in_array($result->status, [SetupSyncStatus::Failed, SetupSyncStatus::Skipped], true));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
