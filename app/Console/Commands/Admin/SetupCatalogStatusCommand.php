<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Models\Admin\SetupSync;
use App\Services\Admin\Setup\SetupRegistry;
use App\Services\Admin\Setup\SetupSyncer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Show whether each setup dataset is in step with the code, failing when one is not, so a deploy can stop on it. */
#[Signature('setup:catalog:status')]
#[Description('Show whether each setup dataset is in step with the code')]
final class SetupCatalogStatusCommand extends Command
{
    /** Execute the console command. */
    public function handle(SetupRegistry $registry, SetupSyncer $syncer): int
    {
        $synced = SetupSync::query()->get()->keyBy('dataset');
        $allInSync = true;
        $rows = [];

        foreach ($registry->all() as $key => $dataset) {
            $state = $syncer->inspect($dataset);
            $allInSync = $allInSync && ! $state->needsSync();
            $rows[] = [$key, $dataset->ownership()->value, "{$dataset->rows()} / at least {$dataset->minimumRows()}", $state->value, $synced->get($key)?->synced_at?->diffForHumans() ?? 'never'];
        }

        $this->table(['Dataset', 'Owner', 'Rows', 'State', 'Last synced'], $rows);

        if (! $allInSync) {
            $this->components->error('The setup data is not in step with the code. Run: php artisan setup:catalog:sync');
        }

        return $allInSync ? self::SUCCESS : self::FAILURE;
    }
}
