<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Models\Admin\ProviderModelSync;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Models\Discovery\ProviderModelSyncer;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Reads one provider's model list into the staging table. One job per
 * provider, so providers are read side by side and one that is down never
 * holds up the others; two reads of the same provider never overlap. A
 * provider that cannot be read is recorded on its sync row and alerted by
 * the syncer, so the job itself does not fail.
 */
class SyncProviderModelsJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    /**
     * @var list<int>
     */
    public array $backoff = [60];

    public int $timeout = 120;

    public function __construct(
        public string $provider,
        public string $trigger,
        public ?string $superAdminId = null,
        public ?string $syncId = null,
    ) {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithoutOverlapping("provider-models:{$this->provider}")->expireAfter(600)->dontRelease()];
    }

    public function handle(ProviderModelSyncer $syncer): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $run = $this->syncId === null ? null : ProviderModelSync::query()->find($this->syncId);
        $actor = $this->superAdminId === null ? null : SuperAdmin::query()->find($this->superAdminId);

        $syncer->sync($this->provider, $this->trigger, $actor, $run);
    }
}
