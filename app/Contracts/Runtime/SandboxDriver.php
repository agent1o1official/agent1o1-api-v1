<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Data\Runtime\SandboxResult;
use App\Exceptions\Runtime\SandboxGone;

/** A provider of cloud computers to run code on. */
interface SandboxDriver
{
    /** Determine whether the driver can be used at all. */
    public function isAvailable(): bool;

    /**
     * Start a computer that stops after this long idle.
     *
     * @return array{id: string, access_token: ?string}
     */
    public function create(int $idleSeconds): array;

    /**
     * Run code on a computer.
     *
     * @throws SandboxGone
     */
    public function run(string $id, ?string $accessToken, string $language, string $code, int $timeoutSeconds): SandboxResult;

    /**
     * Read a file from a computer, getting null when there is none at that path.
     *
     * @throws SandboxGone
     */
    public function readFile(string $id, ?string $accessToken, string $path): ?string;

    /**
     * Keep a computer alive for this long idle.
     *
     * @throws SandboxGone
     */
    public function keepAlive(string $id, int $idleSeconds): void;
}
