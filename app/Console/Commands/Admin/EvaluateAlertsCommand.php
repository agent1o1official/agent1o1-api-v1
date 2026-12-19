<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Alerts\AlertEngine;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Run every alert rule; run every minute. */
#[Signature('super-admin:alerts-evaluate')]
#[Description('Run the super admin alert rules and mail what they find')]
final class EvaluateAlertsCommand extends Command
{
    /** Execute the console command. */
    public function handle(AlertEngine $engine): int
    {
        $summary = $engine->run();
        $this->components->info("Ran {$summary['rules']} rules: {$summary['fired']} fired, {$summary['resolved']} resolved, {$summary['notified']} mailed, {$summary['failed']} failed.");

        return self::SUCCESS;
    }
}
