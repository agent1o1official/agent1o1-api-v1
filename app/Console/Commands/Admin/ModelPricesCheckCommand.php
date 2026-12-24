<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Models\Operations\PriceBookReport;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** List every enabled route the platform pays for without a verified price, failing while there are any: run it before switching price enforcement on, or as a deploy check. */
#[Signature('model-prices:check {--days=7 : The window for call counts}')]
#[Description('Fail while any enabled platform route has no verified price')]
final class ModelPricesCheckCommand extends Command
{
    /** Execute the console command. */
    public function handle(PriceBookReport $report): int
    {
        $data = $report->report(max(1, (int) $this->option('days')));
        $summary = Cast::array($data['summary'] ?? []);
        $blocking = array_values(array_filter(Cast::rows($data['routes'] ?? []), fn (array $route): bool => ($route['would_block'] ?? false) === true));

        $this->line('Price enforcement: '.Cast::string($data['enforcement'] ?? ''));
        $this->line(sprintf('%d enabled routes: %d verified, %d unverified, %d demo, %d unpriced.', Cast::int($summary['routes'] ?? 0), Cast::int($summary['verified'] ?? 0), Cast::int($summary['unverified'] ?? 0), Cast::int($summary['demo'] ?? 0), Cast::int($summary['unpriced'] ?? 0)));

        if ($blocking === []) {
            $this->components->info('Every route the platform pays for has a verified price.');

            return self::SUCCESS;
        }

        $this->table(['Model', 'Route', 'Price', 'Calls', 'Cost'], array_map(fn (array $route): array => [
            Cast::string($route['model'] ?? ''),
            Cast::string($route['provider'] ?? '').':'.Cast::string($route['model_id'] ?? ''),
            Cast::string($route['price_status'] ?? ''),
            number_format(Cast::int($route['calls'] ?? 0)),
            '$'.number_format(Cast::float($route['cost_usd'] ?? 0), 2),
        ], $blocking));
        $this->components->error(count($blocking).' route(s) would be blocked under enforcement. Verify their prices first.');

        return self::FAILURE;
    }
}
