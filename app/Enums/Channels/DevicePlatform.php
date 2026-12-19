<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** What a member's device runs: a phone app, the web app, or the desktop app. */
enum DevicePlatform: string
{
    case Ios = 'ios';
    case Android = 'android';
    case Web = 'web';
    case Desktop = 'desktop';
}
