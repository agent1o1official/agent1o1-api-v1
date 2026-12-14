<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Operations;

use App\Models\Ai\ModelUsageDaily;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** What models were used and what the platform paid for them, from the daily usage rollup; calls on a workspace's own key cost the platform nothing. */
final readonly class ModelUsageReport
{
    public const int MAX_DAYS = 90;

    /**
     * Report usage per provider and model, for everyone or one workspace.
     *
     * @return array{days: int, refreshed_at: ?string, totals: array{calls: int, own_key_calls: int, failed_calls: int, provider_cost_usd: float}, models: list<array<string, mixed>>}
     */
    public function report(int $days, ?string $workspaceId = null): array
    {
        $days = $this->clamp($days);
        $rows = $this->window($days)->when($workspaceId !== null, fn (Builder $query): Builder => $query->where('workspace_id', $workspaceId))
            ->selectRaw('provider, model, own_key, sum(calls) as calls, sum(failed_calls) as failed_calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cache_read_tokens) as cache_read_tokens, sum(cache_write_tokens) as cache_write_tokens, sum(reasoning_tokens) as reasoning_tokens, sum(provider_cost_usd) as cost')
            ->groupBy('provider', 'model', 'own_key')->toBase()->get();

        $models = array_values($rows->map(fn (object $row): array => [
            'provider' => Cast::string($row->provider ?? ''),
            'model' => Cast::string($row->model ?? ''),
            'own_key' => (bool) ($row->own_key ?? false),
            'calls' => Cast::int($row->calls ?? 0),
            'failed_calls' => Cast::int($row->failed_calls ?? 0),
            'input_tokens' => Cast::int($row->input_tokens ?? 0),
            'output_tokens' => Cast::int($row->output_tokens ?? 0),
            'cache_read_tokens' => Cast::int($row->cache_read_tokens ?? 0),
            'cache_write_tokens' => Cast::int($row->cache_write_tokens ?? 0),
            'reasoning_tokens' => Cast::int($row->reasoning_tokens ?? 0),
            'provider_cost_usd' => (bool) ($row->own_key ?? false) ? 0.0 : round(Cast::float($row->cost ?? 0), 6),
        ])->all());
        usort($models, fn (array $a, array $b): int => [$b['provider_cost_usd'], $b['calls']] <=> [$a['provider_cost_usd'], $a['calls']]);
        $latest = ModelUsageDaily::query()->max('updated_at');

        return [
            'days' => $days,
            'refreshed_at' => is_string($latest) ? $latest : null,
            'totals' => [
                'calls' => array_sum(array_column($models, 'calls')),
                'own_key_calls' => array_sum(array_column(array_filter($models, fn (array $model): bool => $model['own_key']), 'calls')),
                'failed_calls' => array_sum(array_column($models, 'failed_calls')),
                'provider_cost_usd' => round(array_sum(array_column($models, 'provider_cost_usd')), 6),
            ],
            'models' => $models,
        ];
    }

    /**
     * Get the workspaces that cost the platform the most.
     *
     * @return list<array{workspace_id: string, name: ?string, calls: int, provider_cost_usd: float}>
     */
    public function topWorkspaces(int $days, int $limit = 20): array
    {
        $rows = $this->window($this->clamp($days))->where('own_key', false)
            ->selectRaw('workspace_id, sum(calls) as calls, sum(provider_cost_usd) as cost')->groupBy('workspace_id')->orderByDesc('cost')->limit($limit)->toBase()->get();
        $names = Workspace::query()->whereIn('id', $rows->pluck('workspace_id')->all())->pluck('name', 'id')->all();

        return array_values($rows->map(function (object $row) use ($names): array {
            $id = Cast::string($row->workspace_id ?? '');

            return ['workspace_id' => $id, 'name' => isset($names[$id]) ? Cast::string($names[$id]) : null, 'calls' => Cast::int($row->calls ?? 0), 'provider_cost_usd' => round(Cast::float($row->cost ?? 0), 6)];
        })->all());
    }

    /**
     * Get calls and platform cost per day, for a trend line.
     *
     * @return list<array{date: string, calls: int, provider_cost_usd: float}>
     */
    public function daily(int $days): array
    {
        $days = $this->clamp($days);
        $byDay = [];

        foreach ($this->window($days)->selectRaw('date, sum(calls) as calls, sum(case when own_key then 0 else provider_cost_usd end) as cost')->groupBy('date')->toBase()->get() as $row) {
            $byDay[substr(Cast::string($row->date ?? ''), 0, 10)] = ['calls' => Cast::int($row->calls ?? 0), 'cost' => Cast::float($row->cost ?? 0)];
        }

        $series = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $series[] = ['date' => $date, 'calls' => $byDay[$date]['calls'] ?? 0, 'provider_cost_usd' => round($byDay[$date]['cost'] ?? 0.0, 6)];
        }

        return $series;
    }

    /**
     * Get the rollup rows within the last days.
     *
     * @return Builder<ModelUsageDaily>
     */
    private function window(int $days): Builder
    {
        return ModelUsageDaily::query()->where('date', '>=', now()->subDays($days - 1)->toDateString());
    }

    /** Keep a day count between 1 and the maximum. */
    private function clamp(int $days): int
    {
        return max(1, min($days, self::MAX_DAYS));
    }
}
