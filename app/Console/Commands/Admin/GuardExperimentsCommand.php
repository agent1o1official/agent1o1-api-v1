<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Intelligence\ExperimentLab;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Stop running experiments whose variant earns under its guard; run hourly. */
#[Signature('super-admin:experiments-guard')]
#[Description('Stop experiments with a variant earning under its guard')]
final class GuardExperimentsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ExperimentLab $lab): int
    {
        foreach ($lab->guard() as $key) {
            $this->components->warn("Stopped {$key}.");
        }

        return self::SUCCESS;
    }
}
