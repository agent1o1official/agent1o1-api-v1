<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Models\Operations\ModelPriceSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Fill missing model prices from the public price list, and report verified ones that no longer match it. */
#[Signature('models:sync-prices {--tolerance=0.02 : How far a verified price may be from the list before it is reported}')]
#[Description('Fill missing model prices from the public list and report drift on verified ones')]
final class SyncModelPricesCommand extends Command
{
    /** Execute the console command. */
    public function handle(ModelPriceSync $sync): int
    {
        try {
            $result = $sync->sync((float) $this->option('tolerance'));
        } catch (Throwable $exception) {
            report($exception);
            $this->components->error("The price list couldn't be read: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $drifted = count($result['drift']);
        $this->components->info("Matched {$result['observed']} models: {$result['created']} prices added, {$result['updated']} updated, {$drifted} drifted.");

        foreach ($result['drift'] as $drift) {
            $this->components->warn("{$drift['provider']}:{$drift['model_id']} is verified at \${$drift['verified']['input']} / \${$drift['verified']['output']}, listed at \${$drift['list']['input']} / \${$drift['list']['output']} per 1M tokens");
        }

        return self::SUCCESS;
    }
}
