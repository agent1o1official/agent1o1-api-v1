<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\AlertStatus;
use App\Models\Admin\AlertEvent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Drop resolved alert events past their keep; run daily. */
#[Signature('super-admin:alerts-prune')]
#[Description('Delete resolved super admin alert events older than the keep period')]
final class PruneAlertsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $deleted = Cast::int(AlertEvent::query()->where('status', AlertStatus::Resolved)->where('resolved_at', '<', now()->subDays(config()->integer('super_admin_alerts.engine.keep_resolved_days', 90)))->delete());
        $this->components->info("Deleted {$deleted} resolved alert events.");

        return self::SUCCESS;
    }
}
