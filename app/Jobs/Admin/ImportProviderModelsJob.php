<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Models\Admin\ProviderModelImport;
use App\Services\Admin\Models\Discovery\ProviderModelImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One chunk of a large import. Each model is imported on its own, so a
 * chunk is never retried (that would try the models that already went in
 * again); the last chunk to finish closes the run.
 */
class ImportProviderModelsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  list<string>  $providerModelIds
     */
    public function __construct(public string $importId, public array $providerModelIds)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    public function handle(ProviderModelImporter $importer): void
    {
        $import = ProviderModelImport::query()->find($this->importId);

        if ($import === null || $import->finished_at !== null) {
            return;
        }

        $importer->process($import, $this->providerModelIds);
    }
}
