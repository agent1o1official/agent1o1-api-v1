<?php

declare(strict_types=1);

namespace App\Jobs\Pages;

use App\Models\Pages\PageGeneration;
use App\Services\Pages\PageGenerations;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Design a page for a generation request on the long-running queue. */
#[Timeout(300)]
#[Tries(1)]
final class GeneratePageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $generationId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Design it. */
    public function handle(PageGenerations $generations): void
    {
        $generation = PageGeneration::query()->with(['page.workflow', 'page.workspace'])->find($this->generationId);

        if ($generation instanceof PageGeneration) {
            $generations->run($generation);
        }
    }

    /** Mark the generation failed when the worker itself gave up. */
    public function failed(?Throwable $exception): void
    {
        PageGeneration::query()->whereKey($this->generationId)->whereIn('status', [PageGeneration::PENDING, PageGeneration::RUNNING])
            ->update(['status' => PageGeneration::FAILED, 'error' => PageGenerations::FAILURE_MESSAGE]);
    }
}
