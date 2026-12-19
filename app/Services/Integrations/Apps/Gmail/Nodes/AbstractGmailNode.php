<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shared request/error-handling for the Gmail node family
 * (docs/NODES_CATALOG.md's "Priority 1" list). Resolves the access token via
 * `UsesConnectedAccount`: a workspace-scoped `ConnectorCredential`
 * referenced by `config['credential_id']`, or a plain `access_token` config
 * field for nodes configured before `ConnectorCredential` existed.
 */
abstract class AbstractGmailNode implements DeclaresEffect, Node
{
    use UsesConnectedAccount;

    private const string BASE_URL = 'https://gmail.googleapis.com/gmail/v1';

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    protected function get(NodeContext $context, string $endpoint, array $config, array $params = []): array
    {
        return $this->call($context, 'get', $endpoint, $config, $params);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    protected function post(NodeContext $context, string $endpoint, array $config, array $params = []): array
    {
        return $this->call($context, 'post', $endpoint, $config, $params);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    protected function put(NodeContext $context, string $endpoint, array $config, array $params = []): array
    {
        return $this->call($context, 'put', $endpoint, $config, $params);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    protected function patch(NodeContext $context, string $endpoint, array $config, array $params = []): array
    {
        return $this->call($context, 'patch', $endpoint, $config, $params);
    }

    /**
     * Gmail answers a delete with an empty 204, so it comes back as an empty array.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    protected function delete(NodeContext $context, string $endpoint, array $config): array
    {
        return $this->call($context, 'delete', $endpoint, $config, []);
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
     * Unlike Slack, Gmail signals failure via a normal HTTP status code, with
     * the error detail under `error.message` in the JSON body.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $params
     *
     * @return array<string, mixed>
     */
    private function call(NodeContext $context, string $method, string $endpoint, array $config, array $params): array
    {
        $token = $this->accessToken($context, $config);

        $request = Http::withToken($token);
        // An empty `query` array would replace a query string already in the endpoint.
        $response = match ($method) {
            'get' => $params === [] ? $request->get(self::BASE_URL.$endpoint) : $request->get(self::BASE_URL.$endpoint, $params),
            'delete' => $request->delete(self::BASE_URL.$endpoint),
            'put' => $request->asJson()->put(self::BASE_URL.$endpoint, $params),
            'patch' => $request->asJson()->patch(self::BASE_URL.$endpoint, $params),
            default => $request->asJson()->post(self::BASE_URL.$endpoint, $params),
        };

        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();

            throw new RuntimeException("Gmail API error [{$endpoint}]: ".Cast::string($message));
        }

        return Cast::array($response->json());
    }
}
