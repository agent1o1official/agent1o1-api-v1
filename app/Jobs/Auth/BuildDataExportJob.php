<?php

declare(strict_types=1);

namespace App\Jobs\Auth;

use App\Enums\Auth\DataExportStatus;
use App\Models\Auth\DataExport;
use App\Services\Auth\DataExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Make someone's data export on the long-running queue. */
#[Timeout(900)]
#[Tries(1)]
final class BuildDataExportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $exportId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Make it; one whose account is gone is skipped. */
    public function handle(DataExports $exports): void
    {
        $export = DataExport::query()->with('user')->find($this->exportId);

        if ($export instanceof DataExport) {
            $exports->build($export);
        }
    }

    /** Mark it failed when the worker was stopped mid-build, so the person can ask again. */
    public function failed(): void
    {
        DataExport::query()->whereKey($this->exportId)->where('status', DataExportStatus::Pending)->update(['status' => DataExportStatus::Failed]);
    }
}
