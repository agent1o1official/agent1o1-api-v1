<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    |
    | The biggest file the knowledge base takes, and the text formats it
    | reads. Text longer than sync_ingest_max_characters is embedded on the
    | queue instead of during the request.
    |
    */

    'max_upload_kilobytes' => (int) env('KNOWLEDGE_MAX_UPLOAD_KILOBYTES', 5120),

    'always_characters' => (int) env('KNOWLEDGE_ALWAYS_CHARACTERS', 24000),

    'sync_ingest_max_characters' => (int) env('KNOWLEDGE_SYNC_INGEST_MAX_CHARACTERS', 20000),

    'allowed_extensions' => ['txt', 'md', 'markdown', 'csv', 'json', 'xml', 'yaml', 'yml', 'html', 'htm'],

    /*
    |--------------------------------------------------------------------------
    | Synced Sources
    |--------------------------------------------------------------------------
    |
    | Web pages and connected apps the knowledge base keeps in sync. Each
    | sync reads up to max_documents_per_sync documents, the rest come on the
    | next one, and sources are synced again every sync_every_minutes.
    |
    */

    'sources' => [
        'max_per_workspace' => 200,
        'max_documents_per_sync' => 50,
        'max_document_characters' => 100000,
        'sync_every_minutes' => 60,
    ],

];
