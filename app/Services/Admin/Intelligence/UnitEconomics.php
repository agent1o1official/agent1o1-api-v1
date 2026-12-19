<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Ai\ModelUsageDaily;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Revenue\SubscriptionLedger;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;

/**
 * Whether customers pay for what their AI use costs: subscription revenue over a window against what the platform's own keys paid providers.
 *
 * Calls on a workspace's own key cost the platform nothing and are left out.
 * Revenue is monthly recurring revenue scaled to the window, in cents, and
 * margin is what is left after the card processor's fee and the AI cost.
 */
final readonly class UnitEconomics
{
    public function __construct(private SubscriptionLedger $ledger) {}

    /**
     * Get the platform's totals.
     *
     * @return array{window_days: int, revenue_cents: int, payment_fees_cents: int, ai_cost_cents: int, margin_cents: int, margin_rate: ?float, subsidised_workspaces: int}
     */
    public function overview(int $days): array
    {
        $customers = $this->customers($days, PHP_INT_MAX);
        $revenue = array_sum(array_column($customers, 'revenue_cents'));
        $fees = array_sum(array_column($customers, 'payment_fees_cents'));
        $cost = array_sum(array_column($customers, 'ai_cost_cents'));

        return [
            'window_days' => $days,
            'revenue_cents' => $revenue,
            'payment_fees_cents' => $fees,
            'ai_cost_cents' => $cost,
            'margin_cents' => $revenue - $fees - $cost,
            'margin_rate' => $revenue === 0 ? null : round(($revenue - $fees - $cost) / $revenue, 4),
            'subsidised_workspaces' => count(array_filter($customers, fn (array $customer): bool => $customer['margin_cents'] < 0)),
        ];
    }

    /**
     * Get each workspace with AI cost or revenue, lowest margin first.
     *
     * @return list<array{workspace_id: string, name: ?string, plan: ?string, revenue_cents: int, payment_fees_cents: int, ai_cost_cents: int, margin_cents: int}>
     */
    public function customers(int $days, int $limit = 50): array
    {
        $costs = [];

        foreach (ModelUsageDaily::query()->where('date', '>=', now()->subDays($days)->toDateString())->where('own_key', false)->selectRaw('workspace_id, sum(provider_cost_usd) as cost')->groupBy('workspace_id')->toBase()->get() as $row) {
            $costs[Cast::string($row->workspace_id ?? '')] = (int) round(Cast::float($row->cost ?? 0) * 100);
        }

        $revenue = [];
        $plans = [];

        foreach ($this->ledger->payingAt(CarbonImmutable::now()) as $row) {
            $revenue[$row['workspace_id']] = ($revenue[$row['workspace_id']] ?? 0) + (int) round($row['mrr'] * $days / 30);
            $plans[$row['workspace_id']] = $row['plan'];
        }

        $ids = array_values(array_unique([...array_keys($costs), ...array_keys($revenue)]));
        $names = Workspace::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
        $rows = array_map(fn (string $id): array => [
            'workspace_id' => $id,
            'name' => isset($names[$id]) ? Cast::string($names[$id]) : null,
            'plan' => $plans[$id] ?? null,
            'revenue_cents' => $revenue[$id] ?? 0,
            'payment_fees_cents' => self::paymentFee($revenue[$id] ?? 0),
            'ai_cost_cents' => $costs[$id] ?? 0,
            'margin_cents' => ($revenue[$id] ?? 0) - self::paymentFee($revenue[$id] ?? 0) - ($costs[$id] ?? 0),
        ], $ids);

        usort($rows, fn (array $a, array $b): int => $a['margin_cents'] <=> $b['margin_cents']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * Get totals per plan, free workspaces under "free".
     *
     * @return list<array{plan: string, workspaces: int, revenue_cents: int, payment_fees_cents: int, ai_cost_cents: int, margin_cents: int}>
     */
    public function plans(int $days): array
    {
        $plans = [];

        foreach ($this->customers($days, PHP_INT_MAX) as $customer) {
            $plan = $customer['plan'] ?? 'free';
            $plans[$plan] ??= ['plan' => $plan, 'workspaces' => 0, 'revenue_cents' => 0, 'payment_fees_cents' => 0, 'ai_cost_cents' => 0, 'margin_cents' => 0];
            $plans[$plan]['workspaces']++;
            $plans[$plan]['revenue_cents'] += $customer['revenue_cents'];
            $plans[$plan]['payment_fees_cents'] += $customer['payment_fees_cents'];
            $plans[$plan]['ai_cost_cents'] += $customer['ai_cost_cents'];
            $plans[$plan]['margin_cents'] += $customer['margin_cents'];
        }

        return array_values($plans);
    }

    /** Get what the card processor keeps of a payment, in cents. */
    public static function paymentFee(int $revenueCents): int
    {
        return (int) round($revenueCents * max(0.0, config()->float('billing.payment_fee_rate', 0.0)));
    }
}
