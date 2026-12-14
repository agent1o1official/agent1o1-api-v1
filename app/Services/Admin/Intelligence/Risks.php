<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Ai\AiCallEvent;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Revenue\GrowthMetrics;
use App\Services\Integrations\Nodes\Cast;

/** Lists of customers worth a look: losing the platform money, likely to leave, or ready to upgrade. */
final readonly class Risks
{
    public function __construct(private UnitEconomics $economics, private GrowthMetrics $growth) {}

    /**
     * Get one list.
     *
     * @return list<array<string, mixed>>
     */
    public function list(string $kind): array
    {
        return match ($kind) {
            'margin-at-risk' => array_values(array_filter($this->economics->customers(30, 200), fn (array $customer): bool => $customer['margin_cents'] < 0 && $customer['ai_cost_cents'] >= 500)),
            'churn' => $this->growth->atRisk(14, 100),
            'abuse' => $this->abuse(),
            default => $this->upgradeCandidates(),
        };
    }

    /**
     * Get workspaces that pay nothing but cost the most in AI over the last week, with their call volume and failure rate.
     *
     * @return list<array<string, mixed>>
     */
    private function abuse(): array
    {
        $paying = Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->pluck('workspace_id')->all();

        return array_values(AiCallEvent::query()->where('occurred_at', '>=', now()->subDays(7))->where('own_key', false)->whereNotNull('workspace_id')->whereNotIn('workspace_id', $paying)
            ->selectRaw("workspace_id, count(*) as calls, sum(case when status = 'failed' then 1 else 0 end) as failed, sum(provider_cost_usd) as cost")
            ->groupBy('workspace_id')->havingRaw('sum(provider_cost_usd) >= ? or count(*) >= ?', [config()->float('model_operations.abuse.cost_usd', 5.0), config()->integer('model_operations.abuse.calls', 1000)])
            ->orderByDesc('cost')->limit(100)->toBase()->get()
            ->map(fn (object $row): array => ['workspace_id' => Cast::string($row->workspace_id ?? ''), 'name' => Workspace::query()->whereKey(Cast::string($row->workspace_id ?? ''))->value('name'), 'calls' => Cast::int($row->calls ?? 0), 'failure_rate' => round(Cast::int($row->failed ?? 0) / max(1, Cast::int($row->calls ?? 0)), 4), 'cost_usd' => round(Cast::float($row->cost ?? 0), 4)])->all());
    }

    /**
     * Get workspaces that used most of their monthly credits.
     *
     * @return list<array<string, mixed>>
     */
    private function upgradeCandidates(): array
    {
        return array_values(UsagePeriod::query()->with('workspace')->where('starts_at', '<=', now())->where('ends_at', '>', now())->where('credits_limit', '>', 0)
            ->whereRaw('credits_used >= credits_limit * 0.9')->limit(100)->get()
            ->map(fn (UsagePeriod $period): array => ['workspace_id' => Cast::string($period->getAttribute('workspace_id')), 'name' => $period->workspace->name ?? null, 'credits_used' => $period->getAttribute('credits_used'), 'credits_limit' => $period->getAttribute('credits_limit')])->all());
    }
}
