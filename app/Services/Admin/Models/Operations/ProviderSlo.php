<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Operations;

use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Services\Integrations\Nodes\Cast;

/**
 * Each provider route's health from the call ledger, held against the service level targets in model_operations.slo.
 *
 * A route with fewer calls than min_calls in the window is shown but never
 * judged, so one failed call on a quiet route raises nothing.
 *
 * @phpstan-type RouteHealth array{route: string, calls: int, success_rate: float, failover_rate: float, p50_ms: ?int, p95_ms: ?int, judged: bool, breaches: list<string>}
 */
final readonly class ProviderSlo
{
    /**
     * Get the targets.
     *
     * @return array{success_rate: float, failover_rate: float, p95_ms: int, min_calls: int}
     */
    public function targets(): array
    {
        return [
            'success_rate' => config()->float('model_operations.slo.success_rate', 0.98),
            'failover_rate' => config()->float('model_operations.slo.failover_rate', 0.1),
            'p95_ms' => config()->integer('model_operations.slo.p95_ms', 30_000),
            'min_calls' => config()->integer('model_operations.slo.min_calls', 20),
        ];
    }

    /**
     * Get each route's health over the last minutes, busiest first.
     *
     * @return list<RouteHealth>
     */
    public function routes(int $windowMinutes): array
    {
        $targets = $this->targets();
        $calls = AiCallEvent::query()->where('occurred_at', '>=', now()->subMinutes($windowMinutes))->get(['provider', 'model', 'status', 'latency_ms']);
        $routes = [];

        foreach ($calls->groupBy(fn (AiCallEvent $call): string => Cast::string($call->getAttribute('provider')).'/'.Cast::string($call->getAttribute('model'))) as $route => $group) {
            $latencies = array_values($group->pluck('latency_ms')->filter()->map(fn (mixed $ms): int => Cast::int($ms))->sort()->values()->all());
            $ok = $group->filter(fn (AiCallEvent $call): bool => $this->statusIs($call, AiCallStatus::Ok))->count();
            $failedOver = $group->filter(fn (AiCallEvent $call): bool => $this->statusIs($call, AiCallStatus::FailedOver))->count();
            $health = [
                'route' => (string) $route,
                'calls' => $group->count(),
                'success_rate' => round($ok / max(1, $group->count()), 4),
                'failover_rate' => round($failedOver / max(1, $group->count()), 4),
                'p50_ms' => $this->percentile($latencies, 0.5),
                'p95_ms' => $this->percentile($latencies, 0.95),
                'judged' => $group->count() >= $targets['min_calls'],
            ];
            $routes[] = [...$health, 'breaches' => $health['judged'] ? $this->breaches($health, $targets) : []];
        }

        usort($routes, fn (array $a, array $b): int => $b['calls'] <=> $a['calls']);

        return $routes;
    }

    /**
     * Name the targets a route misses.
     *
     * @param  array{success_rate: float, failover_rate: float, p95_ms: ?int}  $health
     * @param  array{success_rate: float, failover_rate: float, p95_ms: int, min_calls: int}  $targets
     *
     * @return list<string>
     */
    private function breaches(array $health, array $targets): array
    {
        return array_keys(array_filter([
            'success_rate' => $health['success_rate'] < $targets['success_rate'],
            'failover_rate' => $health['failover_rate'] > $targets['failover_rate'],
            'p95_ms' => $targets['p95_ms'] > 0 && $health['p95_ms'] !== null && $health['p95_ms'] > $targets['p95_ms'],
        ]));
    }

    /** Determine whether a call ended with the status. */
    private function statusIs(AiCallEvent $call, AiCallStatus $status): bool
    {
        $value = $call->getAttribute('status');

        return $value === $status || $value === $status->value;
    }

    /**
     * Get a percentile of sorted values.
     *
     * @param  list<int>  $sorted
     */
    private function percentile(array $sorted, float $rank): ?int
    {
        return $sorted === [] ? null : $sorted[(int) min(count($sorted) - 1, floor($rank * count($sorted)))];
    }
}
