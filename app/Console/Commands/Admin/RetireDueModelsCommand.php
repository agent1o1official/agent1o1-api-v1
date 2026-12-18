<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Retire the models whose retirement date has come, moving what uses them to their replacement; run hourly. */
#[Signature('model-catalog:retire-due')]
#[Description('Retire models whose retirement date has come and move their users to the replacement')]
final class RetireDueModelsCommand extends Command
{
    /** Execute the console command. */
    public function handle(SuperAdminModelLifecycleService $lifecycle): int
    {
        $result = $lifecycle->retireDue();

        foreach ($result['retired'] as $slug => $summary) {
            $this->components->info("Retired {$slug} for {$summary['replacement']}: {$summary['agents']} agents, {$summary['preferences']} preferences, {$summary['workspaces']} workspaces, {$summary['orb_settings']} Orb settings moved.");
        }

        foreach ($result['failed'] as $slug => $error) {
            $this->components->error("Could not retire {$slug}: {$error}");
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
