<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDocs;

use App\Services\Integrations\Options\Concerns\ListsDriveFiles;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * Google Docs documents, newest first.
 */
class GoogleDocsOptions extends HttpOptionsSource
{
    use ListsDriveFiles;

    private const string DOCUMENT_MIME_TYPE = 'application/vnd.google-apps.document';

    public function sources(): array
    {
        return ['google_docs.documents'];
    }

    protected function appName(): string
    {
        return 'Google Docs';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $this->driveFiles($query, self::DOCUMENT_MIME_TYPE);
    }
}
