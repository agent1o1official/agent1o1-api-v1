<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Models\Operations\ModelLifecycle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Retire the models whose announced date has come, moving what uses them to their replacement. */
#[Signature('models:retire-due')]
#[Description('Retire models whose retirement date has passed and move their users to the replacement')]
final class RetireDueModelsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ModelLifecycle $lifecycle, AdminAudit $audit): int
    {
        $result = $lifecycle->retireDue();

        foreach ($result['retired'] as $slug => $summary) {
            $audit->record(null, 'models.retired', ModelCatalog::query()->where('slug', $slug)->first(), ['is_active' => true], $summary, 'Retirement date reached', 'scheduler');
            $this->components->info("Retired [{$slug}] in favour of [{$summary['replacement']}]: {$summary['agents']} agents, {$summary['preferences']} preferences and {$summary['workspaces']} workspace settings moved.");
        }

        foreach ($result['failed'] as $slug => $message) {
            $this->components->error("Could not retire [{$slug}]: {$message}");
        }

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
