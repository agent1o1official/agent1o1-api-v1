<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSlides;

use App\Services\Integrations\Options\Concerns\ListsDriveFiles;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * Google Slides presentations, newest first.
 */
class GoogleSlidesOptions extends HttpOptionsSource
{
    use ListsDriveFiles;

    private const string PRESENTATION_MIME_TYPE = 'application/vnd.google-apps.presentation';

    public function sources(): array
    {
        return ['google_slides.presentations'];
    }

    protected function appName(): string
    {
        return 'Google Slides';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $this->driveFiles($query, self::PRESENTATION_MIME_TYPE);
    }
}
