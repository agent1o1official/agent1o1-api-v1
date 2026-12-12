<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Data\Knowledge\KnowledgeBatch;
use App\Data\Knowledge\KnowledgeDocument;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Nodes\Cast;

/** Read the latest emails in a folder, or matching a search. */
final class OutlookReader implements KnowledgeReader
{
    use ReadsThroughNodes;

    public function configRules(): array
    {
        return [
            'config.folder_id' => ['nullable', 'required_without:config.query', 'string', 'max:500'],
            'config.folder_name' => ['nullable', 'string', 'max:200'],
            'config.query' => ['nullable', 'required_without:config.folder_id', 'string', 'max:500'],
        ];
    }

    /** Read the latest emails. */
    public function read(KnowledgeSource $source, int $limit): KnowledgeBatch
    {
        $folder = Cast::string($source->config['folder_id'] ?? null);
        $listed = $this->node($source, 'outlook_list_messages', array_filter([
            'folder' => $folder !== '' ? $folder : 'inbox',
            'search' => $folder === '' ? Cast::string($source->config['query'] ?? null) : null,
            'max_results' => min($limit, 50),
        ]));

        return new KnowledgeBatch(array_map(function (array $listedMessage) use ($source): KnowledgeDocument {
            $id = Cast::string($listedMessage['id'] ?? '');
            $message = $this->node($source, 'outlook_get_message', ['message_id' => $id]);
            $to = array_map(fn (array $recipient): string => Cast::string(data_get($recipient, 'emailAddress.address')), Cast::rows($message['toRecipients'] ?? []));
            $body = Cast::string(data_get($message, 'body.content'));

            return new KnowledgeDocument(
                $id,
                Cast::string($message['subject'] ?? '') ?: '(no subject)',
                'From: '.Cast::string(data_get($message, 'from.emailAddress.address'))."\nTo: ".implode(', ', $to)."\nDate: ".Cast::string($message['receivedDateTime'] ?? '')."\n\n".trim(html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5)),
                Cast::string($message['webLink'] ?? '') ?: null,
            );
        }, Cast::rows($listed['value'] ?? [])));
    }
}
