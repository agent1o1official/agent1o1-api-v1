<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources;

use App\Contracts\Knowledge\KnowledgeReader;
use App\Enums\Knowledge\KnowledgeSourceType;
use App\Services\Knowledge\Sources\Readers\GitHubReader;
use App\Services\Knowledge\Sources\Readers\GmailReader;
use App\Services\Knowledge\Sources\Readers\GoogleDriveReader;
use App\Services\Knowledge\Sources\Readers\OutlookReader;
use App\Services\Knowledge\Sources\Readers\SlackReader;
use App\Services\Knowledge\Sources\Readers\UrlReader;

/** Get the reader for each kind of knowledge source. */
final class KnowledgeReaders
{
    /** Get the reader for a kind of source. */
    public function for(KnowledgeSourceType $type): KnowledgeReader
    {
        return resolve(match ($type) {
            KnowledgeSourceType::Url => UrlReader::class,
            KnowledgeSourceType::GoogleDrive => GoogleDriveReader::class,
            KnowledgeSourceType::Gmail => GmailReader::class,
            KnowledgeSourceType::Outlook => OutlookReader::class,
            KnowledgeSourceType::GitHub => GitHubReader::class,
            KnowledgeSourceType::Slack => SlackReader::class,
        });
    }
}
