<?php

declare(strict_types=1);

namespace App\Services\Runtime\Sandbox\Drivers;

use App\Contracts\Runtime\SandboxDriver;
use App\Data\Runtime\SandboxResult;
use App\Exceptions\Runtime\DriverOff;

/** No cloud computers: turns aren't offered code running. */
final class OffSandboxDriver implements SandboxDriver
{
    /** Determine whether the driver can be used: never. */
    public function isAvailable(): bool
    {
        return false;
    }

    /**
     * Refuse to start a computer.
     *
     * @return array{id: string, access_token: ?string}
     */
    public function create(int $idleSeconds): array
    {
        throw new DriverOff('Running code');
    }

    /** Refuse to run code. */
    public function run(string $id, ?string $accessToken, string $language, string $code, int $timeoutSeconds): SandboxResult
    {
        throw new DriverOff('Running code');
    }

    /** Refuse to read a file. */
    public function readFile(string $id, ?string $accessToken, string $path): ?string
    {
        throw new DriverOff('Running code');
    }

    /** Refuse to keep a computer alive. */
    public function keepAlive(string $id, int $idleSeconds): void
    {
        throw new DriverOff('Running code');
    }
}
