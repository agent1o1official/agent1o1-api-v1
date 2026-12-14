<?php

declare(strict_types=1);

namespace App\Services\Admin\Intelligence;

use App\Models\Admin\AdminRecommendation;
use App\Services\Admin\Revenue\RevenueMetrics;
use Carbon\CarbonImmutable;

/** The Monday summary: last week against the week before, spend against its forecast, the customers that need a decision, the open recommendations and how accurate the forecasts have been. */
final readonly class WeeklyBriefing
{
    public function __construct(private RevenueMetrics $revenue, private UnitEconomics $economics, private Forecasts $forecasts, private Risks $risks) {}

    /**
     * Build it.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $now = CarbonImmutable::now();

        return [
            'week' => $now->subWeek()->toDateString().' to '.$now->toDateString(),
            'revenue' => $this->revenue->movement($now->subWeek(), $now),
            'revenue_week_before' => $this->revenue->movement($now->subWeeks(2), $now->subWeek()),
            'economics' => $this->economics->overview(7),
            'economics_week_before' => $this->economics->overview(14),
            'spend_next_week' => array_sum(array_column($this->forecasts->aiSpend(7)['projected'], 'value')),
            'forecast_accuracy' => $this->forecasts->accuracy(),
            'losing_money' => array_slice($this->risks->list('margin-at-risk'), 0, 5),
            'likely_to_churn' => array_slice($this->risks->list('churn'), 0, 5),
            'ready_to_upgrade' => array_slice($this->risks->list('upgrade'), 0, 5),
            'open_recommendations' => AdminRecommendation::query()->where('status', 'open')->count(),
        ];
    }
}
