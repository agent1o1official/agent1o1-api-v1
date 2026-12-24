<?php

declare(strict_types=1);

namespace App\Services\Runtime\Browser;

use App\Contracts\Runtime\BrowserDriver;
use Illuminate\Support\Manager;

/** Pick the cloud browser provider from config; only off exists so far. */
final class BrowserManager extends Manager
{
    /** Get the configured driver's name. */
    public function getDefaultDriver(): string
    {
        return config()->string('runtime.browser.driver');
    }

    /** Get the configured driver. */
    public function current(): BrowserDriver
    {
        $driver = $this->driver();

        return $driver instanceof BrowserDriver ? $driver : new OffBrowserDriver;
    }

    /** Create the off driver. */
    protected function createOffDriver(): BrowserDriver
    {
        return new OffBrowserDriver;
    }
}
