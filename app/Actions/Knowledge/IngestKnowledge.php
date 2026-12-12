<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Exceptions\Billing\InsufficientCredits;
use App\Jobs\Knowledge\IngestKnowledgeJob;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Add a document to the knowledge base, replacing an earlier one of the same name; long ones are embedded on the queue.
 */
final readonly class IngestKnowledge
{
    public function __construct(
        private KnowledgeBase $knowledgeBase,
        private CreditGate $creditGate,
    ) {}

    /**
     * Ingest the text, or queue it; null means it was queued.
     *
     * @param  ?array<string, mixed>  $metadata
     *
     * @return ?Collection<int, DocumentEmbedding>
     *
     * @throws InsufficientCredits
     * @throws ValidationException
     */
    public function handle(Workspace $workspace, string $text, ?string $source, string $collection, ?array $metadata = null, ?string $ownerId = null): ?Collection
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;

        if (trim($text) === '') {
            throw ValidationException::withMessages(['text' => 'There is no readable text to add.']);
        }

        if (! mb_check_encoding($text, 'UTF-8')) {
            throw ValidationException::withMessages(['text' => 'The content must be UTF-8 text.']);
        }

        $this->creditGate->assertCanSpend($workspace);
        $revision = (int) (microtime(true) * 1_000_000);

        if (mb_strlen($text) > config()->integer('knowledge.sync_ingest_max_characters', 20000)) {
            dispatch(new IngestKnowledgeJob($workspace->id, $text, $source, $collection, $metadata, $ownerId, $revision));

            return null;
        }

        return $this->knowledgeBase->ingest($workspace, $text, $source, $collection, $metadata, ownerId: $ownerId, replaceSource: true, revision: $revision);
    }
}
