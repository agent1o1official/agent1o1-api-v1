<?php

declare(strict_types=1);

namespace App\Services\Admin\Revenue;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;

/** Product growth: how signups move through the funnel, how many people are active, whether they stay, and which paying workspaces have gone quiet; everything in UTC. */
final readonly class GrowthMetrics
{
    /**
     * Get how many of the people who signed up in the window reached each step, each counted against all signups.
     *
     * @return array<string, mixed>
     */
    public function funnel(int $days): array
    {
        $since = now()->subDays($days);
        $signups = User::query()->where('created_at', '>=', $since);
        $total = (clone $signups)->count();
        $steps = [
            'signed_up' => $total,
            'verified_email' => (clone $signups)->whereNotNull('email_verified_at')->count(),
            'ran_something' => (clone $signups)->whereIn('id', Run::query()->whereNotNull('triggered_by')->select('triggered_by'))->count(),
            'paid' => (clone $signups)->whereIn('id', Workspace::query()->whereIn('id', Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->select('workspace_id'))->select('owner_id'))->count(),
        ];

        return ['window_days' => $days, 'steps' => array_map(fn (int $count): array => ['count' => $count, 'rate' => $total === 0 ? null : round($count / $total, 4)], $steps)];
    }

    /**
     * Get the people who started a run in the last day, week and month.
     *
     * @return array{daily: int, weekly: int, monthly: int}
     */
    public function activeUsers(): array
    {
        $active = fn (int $days): int => Run::query()->where('created_at', '>=', now()->subDays($days))->whereNotNull('triggered_by')->distinct()->count('triggered_by');

        return ['daily' => $active(1), 'weekly' => $active(7), 'monthly' => $active(30)];
    }

    /**
     * Get weekly signup cohorts and the share of each that started a run in each week after.
     *
     * @return list<array{week: string, size: int, retained: list<?float>}>
     */
    public function retention(int $weeks): array
    {
        $start = CarbonImmutable::now()->startOfWeek()->subWeeks($weeks - 1);
        $cohorts = [];

        for ($i = 0; $i < $weeks; $i++) {
            $weekStart = $start->addWeeks($i);
            $users = User::query()->whereBetween('created_at', [$weekStart, $weekStart->endOfWeek()])->pluck('id')->all();
            $retained = [];

            for ($n = 0; $weekStart->addWeeks($n)->lte(now()); $n++) {
                $from = $weekStart->addWeeks($n);
                $retained[] = $users === [] ? null : round(Run::query()->whereIn('triggered_by', $users)->whereBetween('created_at', [$from, $from->endOfWeek()])->distinct()->count('triggered_by') / count($users), 4);
            }

            $cohorts[] = ['week' => $weekStart->toDateString(), 'size' => count($users), 'retained' => $retained];
        }

        return $cohorts;
    }

    /**
     * Get paying workspaces with no run in a while, most valuable first.
     *
     * @return list<array{workspace_id: string, name: string, last_run_at: mixed}>
     */
    public function atRisk(int $quietDays, int $limit): array
    {
        $paying = Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->select('workspace_id');

        return array_values(Workspace::query()->whereIn('id', $paying)
            ->whereNotIn('id', Run::query()->where('created_at', '>=', now()->subDays($quietDays))->select('workspace_id'))
            ->addSelect(['last_run_at' => Run::query()->selectRaw('max(created_at)')->whereColumn('workspace_id', 'workspaces.id')])
            ->oldest('last_run_at')->limit($limit)->get()
            ->map(fn (Workspace $workspace): array => ['workspace_id' => $workspace->id, 'name' => $workspace->name, 'last_run_at' => $workspace->getAttribute('last_run_at')])->all());
    }
}
