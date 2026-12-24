<?php

declare(strict_types=1);

namespace App\Services\Runtime\Sandbox\Drivers;

use App\Contracts\Runtime\SandboxDriver;
use App\Data\Runtime\SandboxResult;
use App\Exceptions\Runtime\SandboxGone;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Run code on E2B code-interpreter computers. */
final class E2bSandboxDriver implements SandboxDriver
{
    private const int CODE_PORT = 49999;

    private const int FILES_PORT = 49983;

    /** Determine whether an API key is set. */
    public function isAvailable(): bool
    {
        return filled(config('runtime.sandbox.e2b.api_key'));
    }

    /**
     * Start a computer.
     *
     * @return array{id: string, access_token: ?string}
     */
    public function create(int $idleSeconds): array
    {
        $response = $this->api()->post('/sandboxes', ['templateID' => config()->string('runtime.sandbox.e2b.template'), 'timeout' => $idleSeconds, ...$this->network()]);
        $this->ensureOk($response, 'start');
        $token = $response->json('envdAccessToken');

        return ['id' => Cast::string($response->json('sandboxID')), 'access_token' => is_string($token) ? $token : null];
    }

    /** Run code, reading its streamed output. */
    public function run(string $id, ?string $accessToken, string $language, string $code, int $timeoutSeconds): SandboxResult
    {
        $started = microtime(true);
        $response = Http::withHeaders(array_filter(['X-Access-Token' => $accessToken]))
            ->timeout($timeoutSeconds + 10)
            ->post('https://'.self::CODE_PORT."-{$id}.".config()->string('runtime.sandbox.e2b.domain').'/execute', ['code' => $code, 'language' => $language]);
        $this->ensureAlive($response);
        $this->ensureOk($response, 'run code');

        $stdout = '';
        $stderr = '';
        $results = [];
        $error = null;

        foreach (preg_split('/\r?\n/', $response->body()) ?: [] as $line) {
            $event = json_decode($line, true);

            if (! is_array($event)) {
                continue;
            }

            match ($event['type'] ?? null) {
                'stdout' => $stdout .= Cast::string($event['text'] ?? null),
                'stderr' => $stderr .= Cast::string($event['text'] ?? null),
                'result' => $results[] = isset($event['text']) ? Cast::string($event['text']) : (isset($event['png']) ? '[image]' : ''),
                'error' => $error = trim(Cast::string($event['name'] ?? 'Error').': '.Cast::string($event['value'] ?? null)."\n".Cast::string($event['traceback'] ?? null)),
                default => null,
            };
        }

        return new SandboxResult($stdout, $stderr, array_values(array_filter($results, fn (string $result): bool => $result !== '')), $error, (int) ceil(microtime(true) - $started));
    }

    /** Read a file through the computer's own file service. */
    public function readFile(string $id, ?string $accessToken, string $path): ?string
    {
        $response = Http::withHeaders(array_filter(['X-Access-Token' => $accessToken]))
            ->timeout(60)
            ->get('https://'.self::FILES_PORT."-{$id}.".config()->string('runtime.sandbox.e2b.domain').'/files', ['path' => $path, 'username' => 'user']);

        // The file service answers 404 both for a missing file and, through the edge, for a stopped computer; only the latter names the sandbox.
        if ($response->status() === 404 && ! str_contains(mb_strtolower($response->body()), 'sandbox')) {
            return null;
        }

        $this->ensureAlive($response);
        $this->ensureOk($response, 'read the file');

        return $response->body();
    }

    /** Push back a computer's idle stop. */
    public function keepAlive(string $id, int $idleSeconds): void
    {
        $this->ensureAlive($this->api()->post("/sandboxes/{$id}/timeout", ['timeout' => $idleSeconds]));
    }

    /**
     * Get the settings that keep a computer off the internet, but for the hosts it may reach.
     *
     * Code runs without asking anyone, so an open connection would let a planted instruction send private data out.
     *
     * @return array<string, mixed>
     */
    private function network(): array
    {
        $hosts = Cast::strings(config()->array('runtime.sandbox.allowed_hosts'));

        return $hosts === [] ? ['allow_internet_access' => false] : ['network' => ['allowOut' => $hosts, 'denyOut' => ['0.0.0.0/0']]];
    }

    /** Get the API client. */
    private function api(): PendingRequest
    {
        return Http::baseUrl(config()->string('runtime.sandbox.e2b.api_url'))->withHeaders(['X-API-Key' => Cast::string(config('runtime.sandbox.e2b.api_key'))])->acceptJson()->timeout(30);
    }

    /** Refuse a computer that stopped. */
    private function ensureAlive(Response $response): void
    {
        if (in_array($response->status(), [404, 502], true)) {
            throw new SandboxGone('The computer stopped.');
        }
    }

    /** Refuse a failed call. */
    private function ensureOk(Response $response, string $what): void
    {
        if ($response->failed()) {
            throw new RuntimeException("The computer failed to {$what} (HTTP {$response->status()}).");
        }
    }
}
