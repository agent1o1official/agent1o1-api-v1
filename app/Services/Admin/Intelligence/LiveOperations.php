<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Ai\AiCallEvent;
use App\Services\Admin\Models\Operations\ProviderSlo;
use App\Services\Integrations\Nodes\Cast;

/** What is happening right now, from the call ledger: today's spend against the platform budget, spend minute by minute over the last hour, and each provider route's health against its targets. */
final readonly class LiveOperations
{
    public function __construct(private ProviderSlo $slo) {}

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $today = (float) AiCallEvent::query()->where('occurred_at', '>=', today())->where('own_key', false)->sum('provider_cost_usd');
        $budget = Cast::float(config('billing.guardrails.platform_daily_budget_usd', 0));
        $calls = AiCallEvent::query()->where('occurred_at', '>=', now()->subHour())->get(['occurred_at', 'provider_cost_usd', 'own_key']);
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

        return [
            'today_spend_usd' => round($today, 4),
            'daily_budget_usd' => $budget,
            'budget_used' => $budget > 0 ? round($today / $budget, 4) : null,
            'spend_by_minute' => array_map(fn (string $minute, float $usd): array => ['minute' => $minute, 'usd' => round($usd, 6)], array_keys($minutes), array_values($minutes)),
            'slo' => $this->slo->targets(),
            'routes' => $this->slo->routes(60),
        ];
    }
}
