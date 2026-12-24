<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Apps\Gmail\Concerns\ShapesGmailMessages;
use App\Services\Integrations\Nodes\Cast;

/** Read the emails under a label or matching a search, newer than the last sync. */
final class GmailReader implements KnowledgeReader
{
    use ReadsInPages;
    use ReadsThroughNodes;
    use ShapesGmailMessages;

    public function configRules(): array
    {
        return [
            'config.label' => ['nullable', 'required_without:config.query', 'string', 'max:200'],
            'config.query' => ['nullable', 'required_without:config.label', 'string', 'max:500'],
        ];
    }

    /** Read the new emails a page at a time; the next sync starts from now only once every page has been read. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $place = $this->place($source->sync_cursor, (string) now()->getTimestamp());
        $label = trim(Cast::string($source->config['label'] ?? null));
        $query = trim(($label !== '' ? 'label:'.preg_replace('/[\s\/]+/', '-', mb_strtolower($label)) : '').' '.Cast::string($source->config['query'] ?? null).($place['since'] !== null ? " after:{$place['since']}" : ''));
        $listing = $this->node($source, 'gmail_list_messages', ['query' => $query, 'max_results' => $limit, 'page_token' => $place['page']]);
        $ids = array_filter(array_map(fn (array $message): string => Cast::string($message['id'] ?? ''), Cast::rows($listing['messages'] ?? [])));

        $documents = array_map(function (string $id) use ($source): KnowledgeDocument {
            $message = $this->flatMessage($this->node($source, 'gmail_get_message', ['message_id' => $id]));

            return new KnowledgeDocument(
                $id,
                Cast::string($message['subject'] ?? '') ?: '(no subject)',
                'From: '.Cast::string($message['from'] ?? '')."\nTo: ".Cast::string($message['to'] ?? '')."\nDate: ".Cast::string($message['date'] ?? '')."\n\n".Cast::string($message['body_text'] ?? ''),
                "https://mail.google.com/mail/u/0/#all/{$id}",
            );
        }, array_values($ids));

        $next = Cast::string($listing['nextPageToken'] ?? '');

        return new KnowledgeBatch($documents, $this->cursorAfter($place, $next === '' ? null : $next));
    }
}
