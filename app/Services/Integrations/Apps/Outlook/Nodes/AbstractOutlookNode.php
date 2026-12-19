<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shared request/error handling for the Outlook node family: mail and
 * calendar through Microsoft Graph, with the account's token resolved by
 * `UsesConnectedAccount` like every other integration.
 */
abstract class AbstractOutlookNode implements DeclaresEffect, Node
{
    use UsesConnectedAccount;

    public const string BASE_URL = 'https://graph.microsoft.com/v1.0';

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $query
     *
     * @return array<string, mixed>
     */
    protected function get(NodeContext $context, string $endpoint, array $config, array $query = []): array
    {
        return $this->call($context, 'get', $endpoint, $config, $query);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    protected function post(NodeContext $context, string $endpoint, array $config, array $body = []): array
    {
        return $this->call($context, 'post', $endpoint, $config, $body);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    protected function patch(NodeContext $context, string $endpoint, array $config, array $body = []): array
    {
        return $this->call($context, 'patch', $endpoint, $config, $body);
    }

    /**
     * An id from a setting, ready to sit in a URL.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function pathId(array $config, string $key, string $label): string
    {
        $value = trim(Cast::string($config[$key] ?? ''));

        return $value !== '' ? rawurlencode($value) : throw new InvalidArgumentException("{$label} is required.");
    }

    /**
     * A required text setting, trimmed.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function requiredText(array $config, string $key, string $label): string
    {
        $value = trim(Cast::string($config[$key] ?? ''));

        return $value !== '' ? $value : throw new InvalidArgumentException("{$label} is required.");
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    protected function delete(NodeContext $context, string $endpoint, array $config): array
    {
        return $this->call($context, 'delete', $endpoint, $config, []);
    }

    /**
     * Graph answers sends, replies and deletes with an empty 202/204, so
     * those come back as `['ok' => true]`.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    private function call(NodeContext $context, string $method, string $endpoint, array $config, array $params): array
    {
        $request = $this->request($this->accessToken($context, $config));

        $response = match ($method) {
            'get' => $request->get(self::BASE_URL.$endpoint, $params),
            'delete' => $request->delete(self::BASE_URL.$endpoint),
            'patch' => $request->asJson()->patch(self::BASE_URL.$endpoint, $params),
            default => $request->asJson()->post(self::BASE_URL.$endpoint, $params),
        };

        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();

            throw new RuntimeException("Outlook API error [{$endpoint}]: ".Cast::string($message));
        }

        return Cast::array($response->json() ?? ['ok' => true]);
    }

    /**
     * Plain-text bodies and UTC times, so results read the same as Gmail's
     * and Google Calendar's.
     */
    private function request(string $token): PendingRequest
    {
        return Http::withToken($token)
            ->withHeaders(['Prefer' => 'outlook.body-content-type="text", outlook.timezone="UTC"'])
            ->timeout(30);
    }

    /**
     * "a@x.test, B <b@y.test>" → Graph recipients.
     *
     * @return list<array{emailAddress: array{address: string}}>
     */
    protected function recipients(mixed $addresses): array
    {
        $recipients = [];

        foreach (preg_split('/[,;]/', Cast::string($addresses)) ?: [] as $address) {
            $address = trim(preg_match('/<([^>]+)>/', $address, $match) ? $match[1] : $address);

            if ($address !== '') {
                $recipients[] = ['emailAddress' => ['address' => $address]];
            }
        }

        return $recipients;
    }
}
