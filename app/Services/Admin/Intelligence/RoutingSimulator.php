<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Data\Ai\ModelRates;
use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Services\Ai\Catalog\ModelPrices;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/**
 * "What if the workflow builder ran on a cheaper model?" Prices the real tokens one model used over the last days on the platform's key at another model's rates, next to that model's recent reliability and speed.
 *
 * Quality is the agent eval suite's to answer, so the result says to run it
 * before switching.
 */
final readonly class RoutingSimulator
{
    public function __construct(private ModelPrices $prices) {}

    /**
     * Simulate moving traffic from one model to another.
     *
     * @return array<string, mixed>
     */
    public function simulate(string $fromProvider, string $fromModel, string $toProvider, string $toModel, ?string $feature, int $days): array
    {
        $usage = AiCallEvent::query()->where('occurred_at', '>=', now()->subDays($days))->where('own_key', false)->where('provider', $fromProvider)->where('model', $fromModel)
            ->when($feature !== null, fn (Builder $query): Builder => $query->where('feature', $feature))
            ->selectRaw('count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cache_read_tokens) as cache_read_tokens, sum(cache_write_tokens) as cache_write_tokens, sum(provider_cost_usd) as cost')
            ->toBase()->first();
        $input = Cast::int($usage->input_tokens ?? 0);
        $output = Cast::int($usage->output_tokens ?? 0);
        $cacheRead = Cast::int($usage->cache_read_tokens ?? 0);
        $cacheWrite = Cast::int($usage->cache_write_tokens ?? 0);
        $rates = $this->prices->for($toProvider, $toModel);
        $current = Cast::float($usage->cost ?? 0);
        $projected = $rates instanceof ModelRates ? ($input * $rates->input + $output * $rates->output + $cacheRead * ($rates->cacheRead ?? $rates->input) + $cacheWrite * ($rates->cacheWrite ?? $rates->input)) / 1_000_000 : null;
        $target = AiCallEvent::query()->where('occurred_at', '>=', now()->subDays(7))->where('provider', $toProvider)->where('model', $toModel);
        $targetCalls = (clone $target)->count();

        return [
            'window_days' => $days,
            'feature' => $feature,
            'calls' => Cast::int($usage->calls ?? 0),
            'tokens' => ['input' => $input, 'output' => $output, 'cache_read' => $cacheRead, 'cache_write' => $cacheWrite],
            'current_cost_usd' => round($current, 4),
            'projected_cost_usd' => $projected === null ? null : round($projected, 4),
            'saving_usd' => $projected === null ? null : round($current - $projected, 4),
            'target' => [
                'priced' => $rates instanceof ModelRates,
                'calls_last_7_days' => $targetCalls,
                'success_rate' => $targetCalls === 0 ? null : round((clone $target)->where('status', AiCallStatus::Ok)->count() / $targetCalls, 4),
                'average_latency_ms' => $targetCalls === 0 ? null : (int) round(Cast::float((clone $target)->avg('latency_ms'))),
            ],
            'note' => 'Cost only. Run the agent eval suite on the target model before switching.',
        ];
    }
}
