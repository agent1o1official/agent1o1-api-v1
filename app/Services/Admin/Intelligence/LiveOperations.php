<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Services\Integrations\Nodes\Cast;

/** What is happening right now, from the call ledger: today's spend against the platform budget, spend minute by minute over the last hour, and each provider route's health. */
final readonly class LiveOperations
{
    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $today = (float) AiCallEvent::query()->where('occurred_at', '>=', today())->where('own_key', false)->sum('provider_cost_usd');
        $budget = Cast::float(config('billing.guardrails.platform_daily_budget_usd', 0));
        $calls = AiCallEvent::query()->where('occurred_at', '>=', now()->subHour())->get(['occurred_at', 'provider', 'model', 'status', 'latency_ms', 'provider_cost_usd', 'own_key']);
        $minutes = [];

        for ($i = 59; $i >= 0; $i--) {
            $minutes[now()->subMinutes($i)->format('H:i')] = 0.0;
        }

        foreach ($calls as $call) {
            $minute = $call->occurred_at->format('H:i');

            if (array_key_exists($minute, $minutes) && ! (bool) $call->getAttribute('own_key')) {
                $minutes[$minute] += Cast::float($call->getAttribute('provider_cost_usd'));
            }
        }

        $routes = [];

        foreach ($calls->groupBy(fn (AiCallEvent $call): string => Cast::string($call->getAttribute('provider')).'/'.Cast::string($call->getAttribute('model'))) as $route => $group) {
            $latencies = array_values($group->pluck('latency_ms')->filter()->map(fn (mixed $ms): int => Cast::int($ms))->sort()->values()->all());
            $ok = $group->filter(fn (AiCallEvent $call): bool => $call->getAttribute('status') === AiCallStatus::Ok || $call->getAttribute('status') === AiCallStatus::Ok->value)->count();
            $failedOver = $group->filter(fn (AiCallEvent $call): bool => $call->getAttribute('status') === AiCallStatus::FailedOver || $call->getAttribute('status') === AiCallStatus::FailedOver->value)->count();
            $routes[] = [
                'route' => (string) $route,
                'calls' => $group->count(),
                'success_rate' => round($ok / max(1, $group->count()), 4),
                'failover_rate' => round($failedOver / max(1, $group->count()), 4),
                'p50_ms' => $this->percentile($latencies, 0.5),
                'p95_ms' => $this->percentile($latencies, 0.95),
            ];
        }

        usort($routes, fn (array $a, array $b): int => $b['calls'] <=> $a['calls']);

        return [
            'today_spend_usd' => round($today, 4),
            'daily_budget_usd' => $budget,
            'budget_used' => $budget > 0 ? round($today / $budget, 4) : null,
            'spend_by_minute' => array_map(fn (string $minute, float $usd): array => ['minute' => $minute, 'usd' => round($usd, 6)], array_keys($minutes), array_values($minutes)),
            'routes' => $routes,
        ];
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
