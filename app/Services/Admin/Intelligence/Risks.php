<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Billing\UsagePeriod;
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
            default => $this->upgradeCandidates(),
        };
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
