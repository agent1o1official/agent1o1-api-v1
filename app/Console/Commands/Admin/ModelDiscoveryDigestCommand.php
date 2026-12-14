<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Models\Discovery\ProviderModelDigest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sends the weekly model discovery digest through the Super Admin alerts:
 * new chat models, price changes to review, gone models and failed reads.
 */
#[Description('Sends the model discovery digest: new models, price changes, gone models and failed provider reads.')]
#[Signature('models:discovery-digest {--days=7 : How many days the digest covers}')]
class ModelDiscoveryDigestCommand extends Command
{
    public function handle(ProviderModelDigest $digest): int
    {
        $summary = $digest->send(max(1, (int) $this->option('days')));

        $this->info(sprintf(
            '%d new chat model(s), %d open price change(s), %d gone model(s), %d failed read(s).',
            array_sum($summary['new']),
            $summary['price_changes']['open'],
            $summary['gone'],
            array_sum($summary['failed_syncs']),
        ));

        return self::SUCCESS;
    }
}
