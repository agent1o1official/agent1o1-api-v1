<?php

declare(strict_types=1);

namespace App\Jobs\Knowledge;

use App\Models\Workspaces\Workspace;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Embed a long document into the knowledge base, replacing an older ingest of it. */
#[Timeout(600)]
#[Tries(3)]
final class IngestKnowledgeJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  ?array<string, mixed>  $metadata
     */
    public function __construct(
        public string $workspaceId,
        public string $text,
        public ?string $source,
        public string $collection,
        public ?array $metadata = null,
        public ?string $ownerId = null,
        public ?int $revision = null,
    ) {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /**
     * Get the seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Execute the job. */
    public function handle(KnowledgeBase $knowledgeBase): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);

        if ($workspace !== null) {
            $knowledgeBase->ingest($workspace, $this->text, $this->source, $this->collection, $this->metadata, ownerId: $this->ownerId, replaceSource: true, revision: $this->revision);
        }
    }
}
