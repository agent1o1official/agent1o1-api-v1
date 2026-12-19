<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Upload Limit
    |--------------------------------------------------------------------------
    |
    | The biggest file the knowledge base takes, in kilobytes.
    |
    */

    'max_upload_kilobytes' => (int) env('KNOWLEDGE_MAX_UPLOAD_KILOBYTES', 5120),

    /*
    |--------------------------------------------------------------------------
    | Always-Included Knowledge
    |--------------------------------------------------------------------------
    |
    | The most characters of whole documents from an agent's always-included
    | collections that go into its context.
    |
    */

    'always_characters' => (int) env('KNOWLEDGE_ALWAYS_CHARACTERS', 24000),

    /*
    |--------------------------------------------------------------------------
    | Inline Ingestion
    |--------------------------------------------------------------------------
    |
    | Text up to this many characters is embedded during the request; anything
    | longer is embedded on the queue.
    |
    */

    'sync_ingest_max_characters' => (int) env('KNOWLEDGE_SYNC_INGEST_MAX_CHARACTERS', 20000),

    /*
    |--------------------------------------------------------------------------
    | Allowed File Types
    |--------------------------------------------------------------------------
    |
    | The text formats the knowledge base reads.
    |
    */

    'allowed_extensions' => ['txt', 'md', 'markdown', 'csv', 'json', 'xml', 'yaml', 'yml', 'html', 'htm'],

    /*
    |--------------------------------------------------------------------------
    | Synced Sources
    |--------------------------------------------------------------------------
    |
    | Web pages and connected apps the knowledge base keeps in sync. Each sync
    | reads up to `max_documents_per_sync` documents, the rest come on the
    | next one, and sources are synced again every `sync_every_minutes`.
    |
    */

    'sources' => [
        'max_per_workspace' => 200,
        'max_documents_per_sync' => 50,
        'max_document_characters' => 100000,
        'sync_every_minutes' => 60,
    ],

];
