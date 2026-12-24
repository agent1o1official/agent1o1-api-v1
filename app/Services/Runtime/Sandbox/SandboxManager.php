<?php

declare(strict_types=1);

namespace App\Services\Runtime\Sandbox;

use App\Contracts\Runtime\SandboxDriver;
use App\Services\Runtime\Sandbox\Drivers\E2bSandboxDriver;
use App\Services\Runtime\Sandbox\Drivers\OffSandboxDriver;
use Illuminate\Support\Manager;

/**
 * Pick the cloud computer provider from config: E2B, or off.
 *
 * @mixin SandboxDriver
 */
final class SandboxManager extends Manager
{
    /** Get the configured driver's name. */
    public function getDefaultDriver(): string
    {
        return config()->string('runtime.sandbox.driver');
    }

    /** Get the configured driver. */
    public function current(): SandboxDriver
    {
        $driver = $this->driver();

        return $driver instanceof SandboxDriver ? $driver : new OffSandboxDriver;
    }

    /** Create the E2B driver. */
    protected function createE2bDriver(): SandboxDriver
    {
        return new E2bSandboxDriver;
    }

    /** Create the off driver. */
    protected function createOffDriver(): SandboxDriver
    {
        return new OffSandboxDriver;
    }
}
