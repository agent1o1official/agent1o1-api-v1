<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Models\Ai\AiEndpoint;
use Laravel\Ai\AiManager;

/**
 * Register the OpenAI-compatible endpoints admins add as Laravel AI providers, named by their slug.
 *
 * A provider in config/ai.php is used as it is. An endpoint is looked up again
 * at most every thirty seconds, so a change or removal takes effect quickly; its
 * config is marked operator_endpoint so it is never mistaken for a static one.
 */
final class OperatorEndpoints
{
    private const int RECHECK_SECONDS = 30;

    /** @var array<string, array{dynamic: bool, at: int, limits: ?array{workspace: ?int, total: ?int}}> */
    private array $seen = [];

    public function __construct(
        private readonly AiManager $ai,
    ) {}

    /** Make sure a provider name is registered, if an endpoint has it. */
    public function ensureRegistered(string $provider): void
    {
        $known = $this->seen[$provider] ?? null;

        $configured = config("ai.providers.{$provider}");

        if ($known === null && is_array($configured) && ! isset($configured['operator_endpoint'])) {
            $this->seen[$provider] = ['dynamic' => false, 'at' => 0, 'limits' => null];

            return;
        }

        if ($known !== null && (! $known['dynamic'] || now()->getTimestamp() - $known['at'] < self::RECHECK_SECONDS)) {
            return;
        }

        $endpoint = AiEndpoint::query()->where('slug', $provider)->where('is_enabled', true)->first();

        if ($endpoint !== null) {
            config(["ai.providers.{$provider}" => $endpoint->providerConfig()]);
        } else {
            $providers = config('ai.providers');
            $providers = is_array($providers) ? $providers : [];
            unset($providers[$provider]);
            config(['ai.providers' => $providers]);
        }

        $this->ai->forgetInstance($provider);
        $this->seen[$provider] = ['dynamic' => true, 'at' => now()->getTimestamp(), 'limits' => $endpoint?->rateLimits()];
    }

    /**
     * Get an endpoint's request limits, if it has any.
     *
     * @return ?array{workspace: ?int, total: ?int}
     */
    public function limitsFor(string $provider): ?array
    {
        $this->ensureRegistered($provider);

        return $this->seen[$provider]['limits'] ?? null;
    }
}
