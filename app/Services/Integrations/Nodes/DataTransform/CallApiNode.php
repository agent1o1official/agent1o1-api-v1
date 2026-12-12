<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\DataTransform;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Http\SafeHttp;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * Generic outbound HTTP request node ("Call API").
 */
#[AsNode(type: 'call_api', category: 'data-transform', icon: 'api')]
class CallApiNode implements DeclaresEffect, Node
{
    public function __construct(private readonly SafeHttp $http) {}

    public function name(): string
    {
        return 'Call API';
    }

    public function description(): string
    {
        return 'Makes a generic outbound HTTP request and returns the status, headers, and body.';
    }

    /**
     * A GET only reads; any other method may change something on a server
     * outside the workspace, and DELETE removes it.
     */
    public function effect(array $config): ActionEffect
    {
        return match (strtoupper(Cast::string($config['method'] ?? 'GET'))) {
            'GET' => ActionEffect::Read,
            'DELETE' => ActionEffect::Destructive,
            default => ActionEffect::External,
        };
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['method', 'url'],
            'properties' => [
                'method' => Field::select('Method', ['GET' => 'GET', 'POST' => 'POST', 'PUT' => 'PUT', 'PATCH' => 'PATCH', 'DELETE' => 'DELETE'], default: 'GET'),
                'url' => [...Field::text('URL', null, 'https://api.example.com/v1/items'), 'format' => 'uri'],
                'headers' => Field::keyValue('Headers'),
                'body' => Field::json('Body', 'JSON request body (ignored for GET).'),
                'timeout_seconds' => Field::advanced(Field::integer('Timeout (seconds)', null, 30, 1, 120)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $method = strtoupper(Cast::string($config['method'] ?? 'GET'));

        $headers = [];

        foreach (is_array($config['headers'] ?? null) ? $config['headers'] : [] as $name => $value) {
            if (is_scalar($value)) {
                $headers[Cast::string($name)] = Cast::string($value);
            }
        }

        $response = $this->http->send(
            $method,
            Cast::string($config['url'] ?? ''),
            $headers,
            $method === 'GET' ? null : Cast::array($config['body'] ?? []),
            timeoutSeconds: max(1, min(120, Cast::int($config['timeout_seconds'] ?? 30))),
        );

        return [
            'status' => $response->status(),
            'headers' => $response->headers(),
            'body' => $response->json() ?? $response->body(),
        ];
    }
}
