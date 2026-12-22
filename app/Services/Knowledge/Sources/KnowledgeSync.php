<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources;

use App\Data\Knowledge\KnowledgeDocument;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Exceptions\ApiException;
use App\Jobs\Knowledge\PutKnowledgeDocumentJob;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Keep a knowledge source's documents in step with where they come from.
 *
 * A sync reads one batch, queues each new or changed document to be embedded
 * on its own, and removes documents a complete batch no longer has. An
 * unchanged document, by its content hash, is left alone and costs nothing.
 */
final readonly class KnowledgeSync
{
    public function __construct(
        private KnowledgeReaders $readers,
        private KnowledgeBase $knowledgeBase,
        private CreditGate $creditGate,
    ) {}

    /** Sync a source and get how many documents were queued; a failure is kept on the source. */
    public function sync(KnowledgeSource $source): int
    {
        $source->forceFill(['status' => KnowledgeSourceStatus::Syncing, 'last_error' => null])->save();
        $queued = 0;

        try {
            $this->assertAccountsStillBelong($source);
            $this->creditGate->assertCanSpend($source->workspace);
            $batch = $this->readers->for($source->type)->read($source, config()->integer('knowledge.sources.max_documents_per_sync', 50));

            foreach ($batch->documents as $document) {
                $document = $this->trimmed($document);

                if ($this->hasChanged($source, $document)) {
                    dispatch(new PutKnowledgeDocumentJob($source->id, $document, $this->configHash($source)));
                    $queued++;
                }
            }

            if ($batch->complete) {
                $source->chunks()->whereNotIn('external_id', array_map(fn (KnowledgeDocument $document): string => $document->externalId, $batch->documents))->delete();
            }

            $source->forceFill(['status' => KnowledgeSourceStatus::Ready, 'sync_cursor' => $batch->cursor ?? $source->sync_cursor, 'last_synced_at' => now()])->save();
        } catch (Throwable $e) {
            report($e);
            $source->forceFill(['status' => KnowledgeSourceStatus::Failed, 'last_error' => Str::limit($this->failure($e), 500)])->save();
        }

        $source->refreshCounts();

        return $queued;
    }

    /**
     * Replace one document's chunks with its new text; an empty text just removes it.
     *
     * One write per document at a time, and a document already stored as it is costs nothing, so a repeated job is harmless.
     */
    public function put(KnowledgeSource $source, KnowledgeDocument $document): void
    {
        Cache::lock('knowledge-document:'.hash('sha256', "{$source->id}|{$document->externalId}"), 120)->block(30, function () use ($source, $document): void {
            if (! $this->hasChanged($source, $document)) {
                return;
            }

            DB::transaction(function () use ($source, $document): void {
                $source->chunks()->where('external_id', $document->externalId)->delete();

                if ($document->text !== '') {
                    $this->knowledgeBase->ingest(
                        $source->workspace,
                        $document->text,
                        Str::limit($document->title ?: 'Untitled', 250),
                        $source->collection,
                        array_filter(['url' => $document->url, 'content_hash' => $this->hash($document), 'source_name' => $source->name]),
                        ownerId: $source->owner_id,
                        knowledgeSourceId: $source->id,
                        externalId: $document->externalId,
                    );
                }
            });

            // The source can be removed while its document is being embedded; its chunks must not outlive it.
            if (KnowledgeSource::query()->whereKey($source->id)->doesntExist()) {
                $source->chunks()->delete();
            }
        });

        $source->refreshCounts();
    }

    /** Get a fingerprint of what a source reads, so documents read with earlier settings are dropped. */
    public function configHash(KnowledgeSource $source): string
    {
        return hash('sha256', (string) json_encode($source->config));
    }

    /**
     * Stop a source reading for, or through the personal account of, someone who has left the workspace.
     *
     * @throws RuntimeException
     */
    private function assertAccountsStillBelong(KnowledgeSource $source): void
    {
        $credential = $source->credential;
        $userIds = array_filter([$source->owner_id, $credential?->scope === ConnectorCredentialScope::Personal ? $credential->created_by : null]);

        foreach (User::query()->findMany(array_unique($userIds)) as $user) {
            if (! $source->workspace->isMember($user)) {
                throw new RuntimeException('The member this source reads for has left the workspace. Remove it, or add it again with another account.');
            }
        }
    }

    /** Cut a document's id and text to what is stored. */
    private function trimmed(KnowledgeDocument $document): KnowledgeDocument
    {
        return new KnowledgeDocument(
            mb_substr($document->externalId, 0, 250),
            KnowledgeBase::storable($document->title),
            Str::limit(trim(KnowledgeBase::storable($document->text)), config()->integer('knowledge.sources.max_document_characters', 100000), ''),
            $document->url === null ? null : KnowledgeBase::storable($document->url),
        );
    }

    /** Determine whether a document differs from what is stored for it. */
    private function hasChanged(KnowledgeSource $source, KnowledgeDocument $document): bool
    {
        $stored = $source->chunks()->where('external_id', $document->externalId)->first();

        return $stored === null ? $document->text !== '' : ($stored->metadata['content_hash'] ?? null) !== $this->hash($document);
    }

    /** Get a document's content hash. */
    private function hash(KnowledgeDocument $document): string
    {
        return hash('sha256', $document->title."\n".$document->text);
    }

    /** Get a failure message fit to show the member. */
    private function failure(Throwable $e): string
    {
        // A database error is a RuntimeException too, but its message holds SQL and values.
        return ($e instanceof ApiException || $e instanceof RuntimeException || $e instanceof InvalidArgumentException) && ! $e instanceof PDOException
            ? $e->getMessage()
            : 'Something went wrong reading this source. Try syncing it again.';
    }
}
