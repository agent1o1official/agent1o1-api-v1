<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\AlertSeverity;
use App\Enums\Admin\AlertStatus;
use App\Models\Admin\AlertEvent;
use App\Services\Admin\Alerts\AlertDelivery;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Send each morning one message listing every alert still open, so none is acknowledged and forgotten; nothing on a quiet day. */
#[Signature('super-admin:alerts-digest')]
#[Description('Send a daily summary of the alerts that are still open')]
final class AlertsDigestCommand extends Command
{
    private const int LISTED = 25;

    /** Execute the console command. */
    public function handle(AlertDelivery $delivery): int
    {
        $open = AlertEvent::query()->where('status', '!=', AlertStatus::Resolved)->latest('last_fired_at')->get();

        if ($open->isEmpty()) {
            $this->components->info('No open alerts.');

            return self::SUCCESS;
        }

        $lines = $open->take(self::LISTED)->map(fn (AlertEvent $event): string => "[{$event->severity->value}/{$event->status->value}] ".Cast::string($event->getAttribute('title')))->implode("\n");
        $critical = $open->contains(fn (AlertEvent $event): bool => $event->severity === AlertSeverity::Critical);

        $delivery->send('alerts_digest', "{$open->count()} alerts still open", [
            'alerts' => $lines,
            'open' => $open->count(),
            'unacknowledged' => $open->where('status', AlertStatus::Open)->count(),
        ], $critical ? 'critical' : 'info');
        $this->components->info("Digest of {$open->count()} open alerts sent.");

        return self::SUCCESS;
    }
}
