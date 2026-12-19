<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;

/** Check the Reverb server takes connections, when live updates go through it. */
final readonly class ReverbCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'reverb';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return ['status' => self::SKIPPED, 'message' => 'Live updates do not go through Reverb here.'];
        }

        $host = is_string($configured = config('broadcasting.connections.reverb.options.host')) && $configured !== '' ? $configured : '127.0.0.1';
        $port = is_numeric($configured = config('broadcasting.connections.reverb.options.port')) ? (int) $configured : 8080;
        $socket = @fsockopen($host, $port, $errorCode, $errorMessage, 2.0);

        if ($socket === false) {
            return ['status' => self::DOWN, 'message' => "Reverb at {$host}:{$port} took no connection: {$errorMessage}", 'details' => ['host' => $host, 'port' => $port]];
        }

        fclose($socket);

        return ['status' => self::HEALTHY, 'message' => 'Reverb takes connections.', 'details' => ['host' => $host, 'port' => $port]];
    }
}
