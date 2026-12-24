<?php

declare(strict_types=1);

namespace App\Services\Runtime\Browser;

use App\Contracts\Runtime\BrowserDriver;

/** No cloud browser: turns aren't offered browsing. */
final class OffBrowserDriver implements BrowserDriver
{
    /** Determine whether the driver can be used: never. */
    public function isAvailable(): bool
    {
        return false;
    }
}
