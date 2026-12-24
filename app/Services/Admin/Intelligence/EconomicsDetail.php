<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Ai\AiCallEvent;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Revenue\SubscriptionLedger;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The finer cuts of unit economics: revenue, AI cost and margin day by day, cost by model and by feature, one customer in detail, and how much of their credits customers use.
 *
 * AI cost is what providers charge the platform, so calls on a customer's own
 * key are left out; revenue per day is monthly recurring revenue over 30.
 */
final readonly class EconomicsDetail
{
    public function __construct(private SubscriptionLedger $ledger, private CreditWallet $wallet) {}

    /**
     * Get revenue, AI cost and margin per day, in cents.
     *
     * @return list<array{date: string, revenue_cents: int, ai_cost_cents: int, margin_cents: int}>
     */
    public function timeseries(int $days): array
    {
        $costs = $this->dailyCosts(null, $days);
        $series = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = CarbonImmutable::now()->subDays($i);
            $revenue = intdiv($this->ledger->mrrAt($day->endOfDay()->min(CarbonImmutable::now())), 30);
            $cost = $costs[$day->toDateString()] ?? 0;
            $series[] = ['date' => $day->toDateString(), 'revenue_cents' => $revenue, 'ai_cost_cents' => $cost, 'margin_cents' => $revenue - $cost];
        }

        return $series;
    }

    /**
     * Get AI cost by provider and model, largest first.
     *
     * @return list<array{provider: string, model: string, calls: int, failed_calls: int, input_tokens: int, output_tokens: int, cost_cents: int, share: float}>
     */
    public function models(int $days): array
    {
        $rows = ModelUsageDaily::query()->where('date', '>=', now()->subDays($days)->toDateString())->where('own_key', false)
            ->selectRaw('provider, model, sum(calls) as calls, sum(failed_calls) as failed_calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(provider_cost_usd) as cost')
            ->groupBy('provider', 'model')->toBase()->get();
        $total = max(1e-9, $rows->sum(fn (object $row): float => Cast::float($row->cost ?? 0)));
        $models = [];

        foreach ($rows as $row) {
            $cost = Cast::float($row->cost ?? 0);
            $models[] = ['provider' => Cast::string($row->provider ?? ''), 'model' => Cast::string($row->model ?? ''), 'calls' => Cast::int($row->calls ?? 0), 'failed_calls' => Cast::int($row->failed_calls ?? 0), 'input_tokens' => Cast::int($row->input_tokens ?? 0), 'output_tokens' => Cast::int($row->output_tokens ?? 0), 'cost_cents' => (int) round($cost * 100), 'share' => round($cost / $total, 4)];
        }

        usort($models, fn (array $a, array $b): int => $b['cost_cents'] <=> $a['cost_cents']);

        return $models;
    }

    /**
     * Get AI cost by product feature, largest first.
     *
     * @return list<array{feature: string, calls: int, failed_calls: int, cost_cents: int, average_cost_cents: float}>
     */
    public function features(int $days): array
    {
        $features = [];

        foreach (AiCallEvent::query()->where('occurred_at', '>=', now()->subDays($days))->where('own_key', false)
            ->selectRaw("feature, count(*) as calls, sum(case when status = 'failed' then 1 else 0 end) as failed_calls, sum(provider_cost_usd) as cost")
            ->groupBy('feature')->toBase()->get() as $row) {
            $calls = Cast::int($row->calls ?? 0);
            $cost = (int) round(Cast::float($row->cost ?? 0) * 100);
            $features[] = ['feature' => Cast::string($row->feature ?? ''), 'calls' => $calls, 'failed_calls' => Cast::int($row->failed_calls ?? 0), 'cost_cents' => $cost, 'average_cost_cents' => $calls === 0 ? 0.0 : round($cost / $calls, 3)];
        }

        usort($features, fn (array $a, array $b): int => $b['cost_cents'] <=> $a['cost_cents']);

        return $features;
    }

    /**
     * Get one customer's economics: what they pay, what their AI costs, by day, model and feature, and their credits.
     *
     * @return array<string, mixed>
     */
    public function customer(Workspace $workspace, int $days): array
    {
        $paying = array_values(array_filter($this->ledger->payingAt(CarbonImmutable::now()), fn (array $row): bool => $row['workspace_id'] === $workspace->id));
        $revenue = (int) round(array_sum(array_column($paying, 'mrr')) * $days / 30);
        $costs = $this->dailyCosts($workspace->id, $days);
        $cost = array_sum($costs);
        $period = UsagePeriod::query()->where('workspace_id', $workspace->id)->where('starts_at', '<=', now())->where('ends_at', '>', now())->first();

        return [
            'workspace' => $workspace->only(['id', 'name', 'slug']),
            'plan' => $paying[0]['plan'] ?? null,
            'window_days' => $days,
            'revenue_cents' => $revenue,
            'ai_cost_cents' => $cost,
            'margin_cents' => $revenue - $cost,
            'daily_cost_cents' => $costs,
            'models' => array_values(ModelUsageDaily::query()->where('workspace_id', $workspace->id)->where('date', '>=', now()->subDays($days)->toDateString())->where('own_key', false)
                ->selectRaw('provider, model, sum(calls) as calls, sum(provider_cost_usd) as cost')->groupBy('provider', 'model')->orderByDesc('cost')->limit(10)->toBase()->get()
                ->map(fn (object $row): array => ['provider' => Cast::string($row->provider ?? ''), 'model' => Cast::string($row->model ?? ''), 'calls' => Cast::int($row->calls ?? 0), 'cost_cents' => (int) round(Cast::float($row->cost ?? 0) * 100)])->all()),
            'features' => array_values(AiCallEvent::query()->where('workspace_id', $workspace->id)->where('occurred_at', '>=', now()->subDays($days))->where('own_key', false)
                ->selectRaw('feature, count(*) as calls, sum(provider_cost_usd) as cost')->groupBy('feature')->orderByDesc('cost')->limit(10)->toBase()->get()
                ->map(fn (object $row): array => ['feature' => Cast::string($row->feature ?? ''), 'calls' => Cast::int($row->calls ?? 0), 'cost_cents' => (int) round(Cast::float($row->cost ?? 0) * 100)])->all()),
            'credits' => ['balance' => $this->wallet->balance($workspace), 'period_used' => Cast::int($period?->getAttribute('credits_used') ?? 0), 'period_limit' => Cast::int($period?->getAttribute('credits_limit') ?? 0)],
        ];
    }

    /**
     * Get how much of their monthly credits customers use this period, overall and by plan.
     *
     * @return array{periods: int, average_percent: ?float, buckets: array<string, int>, by_plan: list<array{plan: string, periods: int, average_percent: float}>}
     */
    public function creditUtilisation(): array
    {
        $buckets = ['under_25' => 0, '25_to_50' => 0, '50_to_90' => 0, '90_and_over' => 0];
        $byPlan = [];
        $total = 0.0;
        $count = 0;
        $plans = [];

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $plans[$row['workspace_id']] = $row['plan'];
        }

        foreach (UsagePeriod::query()->where('starts_at', '<=', now())->where('ends_at', '>', now())->where('credits_limit', '>', 0)->get(['workspace_id', 'credits_used', 'credits_limit']) as $period) {
            $percent = Cast::int($period->getAttribute('credits_used')) / max(1, Cast::int($period->getAttribute('credits_limit'))) * 100;
            $bucket = match (true) {
                $percent < 25 => 'under_25',
                $percent < 50 => '25_to_50',
                $percent < 90 => '50_to_90',
                default => '90_and_over',
            };
            $buckets[$bucket]++;
            $plan = $plans[Cast::string($period->getAttribute('workspace_id'))] ?? 'free';
            $byPlan[$plan][] = $percent;
            $total += $percent;
            $count++;
        }

        $plansOut = [];

        foreach ($byPlan as $plan => $percents) {
            $plansOut[] = ['plan' => (string) $plan, 'periods' => count($percents), 'average_percent' => round(array_sum($percents) / count($percents), 1)];
        }

        return ['periods' => $count, 'average_percent' => $count === 0 ? null : round($total / $count, 1), 'buckets' => $buckets, 'by_plan' => $plansOut];
    }

    /**
     * Get AI cost per day in cents, for one workspace or all.
     *
     * @return array<string, int>
     */
    private function dailyCosts(?string $workspaceId, int $days): array
    {
        $costs = [];

        foreach (ModelUsageDaily::query()->where('date', '>=', now()->subDays($days - 1)->toDateString())->where('own_key', false)
            ->when($workspaceId !== null, fn (Builder $query): Builder => $query->where('workspace_id', $workspaceId))
            ->selectRaw('date, sum(provider_cost_usd) as cost')->groupBy('date')->toBase()->get() as $row) {
            $costs[substr(Cast::string($row->date ?? ''), 0, 10)] = (int) round(Cast::float($row->cost ?? 0) * 100);
        }

        return $costs;
    }
}
