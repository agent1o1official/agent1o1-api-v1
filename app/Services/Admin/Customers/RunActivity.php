<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Enums\Runs\RunStatus;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** How busy and how healthy a customer's runs were over the last two weeks, counted by the database. */
final readonly class RunActivity
{
    public const int DAYS = 14;

    /**
     * Count them.
     *
     * @param  Builder<Run>  $runs
     *
     * @return array<string, mixed>
     */
    public function of(Builder $runs): array
    {
        $today = today();
        $weekStart = $today->subDays(6)->toDateString();
        $perDay = [];

        for ($i = self::DAYS - 1; $i >= 0; $i--) {
            $perDay[$today->subDays($i)->toDateString()] = 0;
        }

        $totals = ['last_7_days' => 0, 'failed_last_7_days' => 0, 'previous_7_days' => 0, 'failed_previous_7_days' => 0];
        $rows = (clone $runs)->where('created_at', '>=', $today->subDays(self::DAYS - 1))
            ->selectRaw('date(created_at) as day, status, count(*) as total')->groupByRaw('date(created_at), status')->toBase()->get();

        foreach ($rows as $row) {
            $day = Cast::string($row->day ?? '');
            $total = Cast::int($row->total ?? 0);
            $failed = Cast::string($row->status ?? '') === RunStatus::Failed->value ? $total : 0;
            $perDay[$day] = ($perDay[$day] ?? 0) + $total;
            $window = $day >= $weekStart ? 'last_7_days' : 'previous_7_days';
            $totals[$window] += $total;
            $totals['failed_'.$window] += $failed;
        }

        $recent = (clone $runs)->where('created_at', '>', now()->subDay());

        return [
            'days' => self::DAYS,
            'per_day' => array_map(fn (string $date, int $value): array => ['date' => $date, 'value' => $value], array_keys($perDay), $perDay),
            ...$totals,
            'last_24_hours' => (clone $recent)->count(),
            'failed_last_24_hours' => (clone $recent)->where('status', RunStatus::Failed)->count(),
            'last_run_at' => (clone $runs)->max('created_at'),
        ];
    }
}
