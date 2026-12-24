<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup;

use App\Contracts\Admin\SetupDataset;
use App\Data\Admin\SetupSyncResult;
use App\Enums\Admin\SetupDatasetState;
use App\Enums\Admin\SetupSyncStatus;
use App\Models\Admin\SetupSync;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Bring the setup datasets up to date with the code, in dependency order, and record what was done.
 *
 * A dataset whose code and rows are already in step is skipped without a single write; one that fails keeps those
 * that depend on it from running.
 */
final readonly class SetupSyncer
{
    private const string LOCK = 'setup:catalog:sync';

    /** Create a new syncer. */
    public function __construct(private SetupRegistry $registry) {}

    /**
     * Sync them, or with a dry run say what a sync would do.
     *
     * @param  list<string>  $only  dataset keys; what they depend on comes along
     *
     * @return list<SetupSyncResult>
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function sync(array $only = [], bool $force = false, bool $dryRun = false): array
    {
        $datasets = $only === [] ? $this->registry->all() : $this->registry->only($only);

        if ($dryRun) {
            return $this->run($datasets, $force, true);
        }

        $lock = Cache::lock(self::LOCK, 900);

        if (! $lock->get()) {
            throw new RuntimeException('Another setup sync is already running.');
        }

        try {
            return $this->run($datasets, $force, false);
        } finally {
            $lock->release();
        }
    }

    /** Tell where a dataset stands against the code. */
    public function inspect(SetupDataset $dataset): SetupDatasetState
    {
        $record = SetupSync::query()->where('dataset', $dataset->key())->first();

        return match (true) {
            ! $record instanceof SetupSync => SetupDatasetState::NeverSynced,
            $record->status === SetupSyncStatus::Failed => SetupDatasetState::Failed,
            $dataset->rows() < $dataset->minimumRows() => SetupDatasetState::Incomplete,
            $record->checksum !== $this->checksum($dataset) => SetupDatasetState::OutOfDate,
            default => SetupDatasetState::InSync,
        };
    }

    /** Get the checksum of a dataset's code and data files. */
    public function checksum(SetupDataset $dataset): string
    {
        $parts = [$dataset->key(), (string) $dataset->version()];

        foreach ($dataset->sources() as $path) {
            $parts[] = is_file($path) ? (string) hash_file('sha256', $path) : "missing:{$path}";
        }

        return hash('sha256', implode('|', $parts));
    }

    /**
     * Sync the datasets in order.
     *
     * @param  array<string, SetupDataset>  $datasets
     *
     * @return list<SetupSyncResult>
     */
    private function run(array $datasets, bool $force, bool $dryRun): array
    {
        $results = [];
        $failed = [];

        foreach ($datasets as $key => $dataset) {
            $blockedBy = array_values(array_intersect($dataset->dependencies(), $failed));
            $rows = $dataset->rows();

            if ($blockedBy !== []) {
                $failed[] = $key;
                $results[] = new SetupSyncResult($key, SetupSyncStatus::Skipped, $rows, $rows, 'Depends on '.implode(', ', $blockedBy).', which failed.');

                continue;
            }

            if ($dryRun && ($problems = $dataset->problems()) !== []) {
                $failed[] = $key;
                $results[] = new SetupSyncResult($key, SetupSyncStatus::Failed, $rows, $rows, implode(' ', $problems));

                continue;
            }

            $state = $this->inspect($dataset);

            if (! $force && ! $state->needsSync()) {
                $results[] = new SetupSyncResult($key, SetupSyncStatus::Unchanged, $rows, $rows);

                continue;
            }

            if ($dryRun) {
                $results[] = new SetupSyncResult($key, SetupSyncStatus::Pending, $rows, $rows, $state->value);

                continue;
            }

            $result = $this->apply($dataset);

            if ($result->status === SetupSyncStatus::Failed) {
                $failed[] = $key;
            }

            $results[] = $result;
        }

        return $results;
    }

    /** Write one dataset and record the outcome. */
    private function apply(SetupDataset $dataset): SetupSyncResult
    {
        $before = $dataset->rows();
        $checksum = $this->checksum($dataset);
        $problems = $dataset->problems();
        $error = null;

        if ($problems !== []) {
            $error = implode(' ', $problems);
        } else {
            try {
                DB::transaction($dataset->apply(...));
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        $after = $dataset->rows();

        if ($error === null && $after < $dataset->minimumRows()) {
            $error = "Only {$after} rows after syncing; expected at least {$dataset->minimumRows()}.";
        }

        $status = $error === null ? SetupSyncStatus::Applied : SetupSyncStatus::Failed;
        SetupSync::query()->updateOrCreate(['dataset' => $dataset->key()], ['checksum' => $checksum, 'version' => $dataset->version(), 'status' => $status, 'rows_before' => $before, 'rows_after' => $after, 'error' => $error, 'synced_at' => now()]);

        return new SetupSyncResult($dataset->key(), $status, $before, $after, $error);
    }
}
