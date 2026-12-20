<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Ask the Reverb server's own health endpoint whether it is serving, when live updates go through it.
 *
 * The URL is an internal one, not the public REVERB_HOST: that points at the
 * proxy in front of Reverb, on another port.
 */
final readonly class ReverbCheck implements HealthCheck
{
    private const int TIMEOUT_SECONDS = 2;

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

        $url = config()->string('reverb.servers.reverb.health_url');

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->connectTimeout(self::TIMEOUT_SECONDS)->get($url);
        } catch (ConnectionException $exception) {
            return ['status' => self::DOWN, 'message' => "Reverb did not answer at {$url}.", 'details' => ['url' => $url, 'error' => $exception->getMessage()]];
        }

        if (! $response->successful()) {
            return ['status' => self::DOWN, 'message' => "Reverb answered {$response->status()} at {$url}.", 'details' => ['url' => $url, 'status' => $response->status()]];
        }

        return ['status' => self::HEALTHY, 'message' => 'Reverb is serving.', 'details' => ['url' => $url, 'status' => $response->status()]];
    }
}
