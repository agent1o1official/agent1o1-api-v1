<?php

declare(strict_types=1);

namespace App\Services\Admin\Models;

use App\Models\Ai\ModelUsageDaily;
use App\Services\Integrations\Nodes\Cast;

/** How much each model was used over a window and what the platform's own keys paid the providers for it. */
final readonly class ModelUsage
{
    /**
     * Sum it per provider and model, busiest first.
     *
     * @return list<array{provider: string, model: string, calls: int, failed_calls: int, input_tokens: int, output_tokens: int, platform_cost_usd: float, own_key_calls: int}>
     */
    public function byModel(int $days): array
    {
        $rows = ModelUsageDaily::query()->where('date', '>=', now()->subDays($days)->toDateString())
            ->selectRaw('provider, model, sum(calls) as calls, sum(failed_calls) as failed_calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
            ->selectRaw('sum(case when own_key then 0 else provider_cost_usd end) as platform_cost_usd, sum(case when own_key then calls else 0 end) as own_key_calls')
            ->groupBy('provider', 'model')->orderByDesc('calls')->toBase()->get();

        return array_values($rows->map(fn (object $row): array => [
            'provider' => Cast::string($row->provider ?? ''),
            'model' => Cast::string($row->model ?? ''),
            'calls' => Cast::int($row->calls ?? 0),
            'failed_calls' => Cast::int($row->failed_calls ?? 0),
            'input_tokens' => Cast::int($row->input_tokens ?? 0),
            'output_tokens' => Cast::int($row->output_tokens ?? 0),
            'platform_cost_usd' => round(Cast::float($row->platform_cost_usd ?? 0), 4),
            'own_key_calls' => Cast::int($row->own_key_calls ?? 0),
        ])->all());
    }
}
