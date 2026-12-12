<?php

declare(strict_types=1);

namespace App\Enums\Knowledge;

/** Where a synced knowledge source reads from: a web page or a connected app. */
enum KnowledgeSourceType: string
{
    case Url = 'url';
    case GoogleDrive = 'google_drive';
    case Gmail = 'gmail';
    case Outlook = 'outlook';
    case GitHub = 'github';
    case Slack = 'slack';

    /** Get the key of the app it reads through, or null for a web page. */
    public function connector(): ?string
    {
        return $this === self::Url ? null : $this->value;
    }
}
