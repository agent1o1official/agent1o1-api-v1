<?php

declare(strict_types=1);

namespace App\Jobs\Knowledge;

use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Sources\KnowledgeSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Embed one new or changed document of a knowledge source, replacing its earlier chunks. */
#[Timeout(85)]
#[Tries(3)]
final class PutKnowledgeDocumentJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sourceId,
        public KnowledgeDocument $document,
        public ?string $configHash = null,
    ) {}

    /**
     * Get the seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Execute the job; a source removed, or set to read something else, meanwhile is skipped. */
    public function handle(KnowledgeSync $sync): void
    {
        $source = KnowledgeSource::query()->find($this->sourceId);

        if ($source !== null && ($this->configHash === null || $this->configHash === $sync->configHash($source))) {
            $sync->put($source, $this->document);
        }
    }
}
