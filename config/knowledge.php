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

    'sync_ingest_max_characters' => (int) env('KNOWLEDGE_SYNC_INGEST_MAX_CHARACTERS', 20000),

    'allowed_extensions' => ['txt', 'md', 'markdown', 'csv', 'json', 'xml', 'yaml', 'yml', 'html', 'htm'],

];
