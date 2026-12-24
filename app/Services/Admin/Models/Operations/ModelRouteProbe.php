<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Operations;

use App\Ai\Agents\Admin\RouteProbeAgent;
use App\Data\Ai\TokenUsage;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Catalog\ModelPrices;
use App\Services\Ai\Routing\OperatorEndpoints;
use App\Services\Ai\Usage\UsagePricer;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one tiny real prompt down a single route and reports whether it
 * answered, how fast, and what it cost. Always the platform's own key (the
 * provider is named explicitly, so no workspace key is ever in play): the
 * point is to know the route works *before* a customer's call finds out.
 */
class ModelRouteProbe
{
    public function __construct(
        private readonly OperatorEndpoints $endpoints,
        private readonly ModelPrices $prices,
        private readonly UsagePricer $pricer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function probe(string $provider, string $model): array
    {
        $this->endpoints->ensureRegistered($provider);

        if (! ModelCatalogResolver::providerIsConfigured($provider)) {
            return $this->failed('The platform has no key for this provider, so there is nothing to test with.');
        }

        $startedAt = now();

        try {
            $response = new RouteProbeAgent()->prompt('Health check.', provider: [$provider => $model]);
        } catch (Throwable $exception) {
            return $this->failed(Str::limit($exception->getMessage(), 300, ''), (int) $startedAt->diffInMilliseconds(now()));
        }

        $usage = TokenUsage::fromSdk($response->usage);

        return [
            'ok' => true,
            'latency_ms' => (int) $startedAt->diffInMilliseconds(now()),
            ...$usage->toArray(),
            'estimated_cost_usd' => round($this->pricer->dollars($usage, $this->prices->fallbackFor($provider, $model)), 6),
            'message' => 'The route answered.',
        ];
    }

    /**
     * @return array{ok: bool, latency_ms: ?int, input_tokens: ?int, output_tokens: ?int, prompt_tokens: ?int, completion_tokens: ?int, estimated_cost_usd: ?float, message: string}
     */
    private function failed(string $message, ?int $latencyMs = null): array
    {
        return [
            'ok' => false,
            'latency_ms' => $latencyMs,
            'input_tokens' => null,
            'output_tokens' => null,
            'prompt_tokens' => null,
            'completion_tokens' => null,
            'estimated_cost_usd' => null,
            'message' => $message,
        ];
    }
}
