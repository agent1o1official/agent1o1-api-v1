<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\UsesConnectedAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shared request/error-handling for the Slack node family
 * (docs/NODES_CATALOG.md's "Priority 1" list). Resolves the access token via
 * `UsesConnectedAccount`: a workspace-scoped `ConnectorCredential`
 * referenced by `config['credential_id']`, or a plain `access_token` config
 * field for nodes configured before `ConnectorCredential` existed.
 */
abstract class AbstractSlackNode implements DeclaresEffect, Node
{
    use UsesConnectedAccount;

    private const string BASE_URL = 'https://slack.com/api/';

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
     * Slack's API always answers 200 and signals failure via a body-level
     * `ok: false` + `error` code, not an HTTP status, so a normal
     * `$response->throw()` would never catch a Slack-side failure.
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
        $response = $method === 'get'
            ? $request->get(self::BASE_URL.$endpoint, $params)
            : $request->asJson()->post(self::BASE_URL.$endpoint, $params);

        $body = $response->json() ?? [];

        if ((data_get($body, 'ok') ?? false) !== true) {
            throw new RuntimeException('Slack API error ['.$endpoint.']: '.Cast::string(data_get($body, 'error') ?? 'unknown_error'));
        }

        return Cast::array($body);
    }
}
