<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Pricing\MarginFloor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** List the plans and packs on sale whose margin falls under the floor, alerting super admins; run daily. */
#[Signature('billing:margin-check')]
#[Description('Report plans and credit packs on sale below the margin floor')]
final class MarginCheckCommand extends Command
{
    /** Execute the console command. */
    public function handle(MarginFloor $marginFloor, SecurityAlerter $alerter): int
    {
        $breaches = $marginFloor->onSaleBreaches();

        if ($breaches === []) {
            $this->components->info(sprintf('Everything on sale is above the %d%% margin floor.', (int) round($marginFloor->floor() * 100)));

            return self::SUCCESS;
        }

        $this->table(['Item', 'Interval', 'Price (cents)', 'Credits', 'Cost (cents)', 'Margin'], array_map(fn (array $breach): array => [$breach['item'], $breach['interval'] ?? 'pack', $breach['price_cents'], $breach['credits'], $breach['cost_cents'], round($breach['margin_rate'] * 100, 1).'%'], $breaches));
        $alerter->raise('margin_floor', sprintf('%d prices on sale are under the %d%% margin floor.', count($breaches), (int) round($marginFloor->floor() * 100)), ['breaches' => $breaches]);

        return self::FAILURE;
    }
}
