<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Runs\RunStatus;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Subscription;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** The numbers on the super admin dashboard, counted from this database; money lives with the payment providers, so revenue is elsewhere. */
final readonly class PlatformStats
{
    public const array METRICS = ['signups', 'workspaces', 'runs', 'failed_runs', 'credits'];

    /**
     * Get the headline numbers for a window of days, cached for a minute.
     *
     * @return array<string, mixed>
     */
    public function overview(int $days): array
    {
        return Cast::array(Cache::remember("super-admin-stats:overview:{$days}", 60, function () use ($days): array {
            $since = now()->subDays($days);
            $byStatus = [];

            foreach (Run::query()->where('created_at', '>=', $since)->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->get() as $row) {
                $byStatus[Cast::string($row->status ?? '')] = Cast::int($row->total ?? 0);
            }

            $completed = $byStatus[RunStatus::Completed->value] ?? 0;
            $failed = $byStatus[RunStatus::Failed->value] ?? 0;

            return [
                'window_days' => $days,
                'users' => ['total' => User::query()->count(), 'new' => User::query()->where('created_at', '>=', $since)->count(), 'suspended' => User::query()->whereNotNull('suspended_at')->count()],
                'workspaces' => [
                    'total' => Workspace::query()->count(),
                    'new' => Workspace::query()->where('created_at', '>=', $since)->count(),
                    'suspended' => Workspace::query()->whereNotNull('suspended_at')->count(),
                    'active' => Run::query()->where('created_at', '>=', $since)->distinct()->count('workspace_id'),
                ],
                'runs' => ['total' => array_sum($byStatus), 'by_status' => $byStatus, 'success_rate' => $completed + $failed === 0 ? null : round($completed / ($completed + $failed), 4)],
                'credits_consumed' => Cast::int(CreditTransaction::query()->where('created_at', '>=', $since)->sum('credits')),
                'paid_subscriptions' => Subscription::query()->entitling()->count(),
            ];
        }));
    }

    /**
     * Get one value per day, zero-filled, for a metric.
     *
     * @return list<array{date: string, value: int}>
     */
    public function timeseries(string $metric, CarbonInterface $from, CarbonInterface $to): array
    {
        /** @var Builder<Model> $query */
        $query = match ($metric) {
            'signups' => User::query(),
            'workspaces' => Workspace::query(),
            'failed_runs' => Run::query()->where('status', RunStatus::Failed),
            'credits' => CreditTransaction::query(),
            default => Run::query(),
        };
        $query->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw($metric === 'credits' ? 'date(created_at) as day, sum(credits) as total' : 'date(created_at) as day, count(*) as total');
        $totals = [];

        foreach ($query->groupByRaw('date(created_at)')->toBase()->get() as $row) {
            $totals[Cast::string($row->day ?? '')] = Cast::int($row->total ?? 0);
        }

        $series = [];

        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $series[] = ['date' => $day->toDateString(), 'value' => $totals[$day->toDateString()] ?? 0];
        }

        return $series;
    }

    /**
     * Get the workspaces that used the most credits lately.
     *
     * @return list<array{workspace_id: string, name: ?string, credits: int}>
     */
    public function topWorkspaces(int $days, int $limit = 10): array
    {
        $rows = CreditTransaction::query()->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('workspace_id, sum(credits) as credits')->groupBy('workspace_id')->orderByDesc('credits')->limit($limit)->toBase()->get();
        $names = Workspace::query()->whereIn('id', $rows->pluck('workspace_id')->all())->pluck('name', 'id')->all();

        return array_values($rows->map(fn (object $row): array => ['workspace_id' => Cast::string($row->workspace_id ?? ''), 'name' => isset($names[Cast::string($row->workspace_id ?? '')]) ? Cast::string($names[Cast::string($row->workspace_id ?? '')]) : null, 'credits' => Cast::int($row->credits ?? 0)])->all());
    }
}
