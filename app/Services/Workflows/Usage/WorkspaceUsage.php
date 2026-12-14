<?php

declare(strict_types=1);

namespace App\Services\Workflows\Usage;

use App\Enums\Runs\RunStatus;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A workspace's own view of its work and spending: how runs went, where credits went by day and by kind of work, which workflows and agents spent most, and which models did the work.
 *
 * Only credits and counts: what a model costs the platform is never shown.
 */
final readonly class WorkspaceUsage
{
    public function __construct(private CreditUseReporters $reporters) {}

    /**
     * Get run totals, a daily series and the busiest workflows over the last days, for one workflow when given.
     *
     * @return array<string, mixed>
     */
    public function runStats(string $workspaceId, int $days, ?string $workflowId): array
    {
        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $runs = fn (): Builder => Run::query()->where('workspace_id', $workspaceId)->whereNull('parent_run_id')->where('created_at', '>=', $since)->when($workflowId !== null, fn (Builder $query): Builder => $query->where('workflow_id', $workflowId));
        $byStatus = [];

        foreach ($runs()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->get() as $row) {
            $byStatus[Cast::string($row->status ?? '')] = Cast::int($row->total ?? 0);
        }

        $finished = ($byStatus[RunStatus::Completed->value] ?? 0) + ($byStatus[RunStatus::Failed->value] ?? 0);
        $daily = [];

        foreach ($runs()->get(['created_at', 'status']) as $run) {
            $day = $run->created_at?->toDateString() ?? '';
            $daily[$day] ??= ['runs' => 0, 'failed' => 0];
            $daily[$day]['runs']++;
            $daily[$day]['failed'] += $run->status === RunStatus::Failed ? 1 : 0;
        }

        return [
            'days' => $days,
            'workflow_id' => $workflowId,
            'totals' => ['runs' => array_sum($byStatus), 'by_status' => $byStatus, 'success_rate' => $finished === 0 ? null : round(($byStatus[RunStatus::Completed->value] ?? 0) / $finished, 4)],
            'in_flight' => Run::query()->where('workspace_id', $workspaceId)->whereIn('status', [RunStatus::Pending, RunStatus::Running])->count(),
            'series' => $this->series($since, $days, fn (string $day): array => ['date' => $day, ...($daily[$day] ?? ['runs' => 0, 'failed' => 0])]),
            'top_workflows' => array_values(Run::query()->where('workspace_id', $workspaceId)->whereNotNull('workflow_id')->whereNull('parent_run_id')->where('created_at', '>=', $since)
                ->selectRaw('workflow_id, count(*) as runs')->groupBy('workflow_id')->orderByDesc('runs')->limit(5)->toBase()->get()
                ->map(fn (object $row): array => ['id' => Cast::string($row->workflow_id ?? ''), 'name' => Workflow::query()->whereKey(Cast::string($row->workflow_id ?? ''))->value('name'), 'runs' => Cast::int($row->runs ?? 0)])->all()),
        ];
    }

    /**
     * Get where the credits went over the last days: total, daily, by kind of work, top workflows and agents, and the models used.
     *
     * @return array<string, mixed>
     */
    public function creditUsage(string $workspaceId, int $days): array
    {
        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $spent = fn (): Builder => CreditTransaction::query()->where('workspace_id', $workspaceId)->where('created_at', '>=', $since);
        $daily = [];

        foreach ($spent()->get(['created_at', 'credits']) as $charge) {
            $day = $charge->created_at?->toDateString() ?? '';
            $daily[$day] = ($daily[$day] ?? 0) + Cast::int($charge->getAttribute('credits'));
        }

        $result = [
            'days' => $days,
            'total_credits' => (int) $spent()->sum('credits'),
            'series' => $this->series($since, $days, fn (string $day): array => ['date' => $day, 'credits' => $daily[$day] ?? 0]),
            'by_kind' => array_values($spent()->selectRaw('source_type, count(*) as charges, sum(credits) as credits')->groupBy('source_type')->orderByDesc('credits')->toBase()->get()
                ->map(fn (object $row): array => ['kind' => Cast::string($row->source_type ?? ''), 'charges' => Cast::int($row->charges ?? 0), 'credits' => Cast::int($row->credits ?? 0)])->all()),
            'top_workflows' => $this->topWorkflows($workspaceId, $since),
            'models' => array_values(ModelUsageDaily::query()->where('workspace_id', $workspaceId)->where('date', '>=', $since->toDateString())
                ->selectRaw('provider, model, sum(calls) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(case when own_key then calls else 0 end) as own_key_calls')
                ->groupBy('provider', 'model')->orderByDesc('calls')->limit(20)->toBase()->get()
                ->map(fn (object $row): array => ['provider' => Cast::string($row->provider ?? ''), 'model' => Cast::string($row->model ?? ''), 'calls' => Cast::int($row->calls ?? 0), 'input_tokens' => Cast::int($row->input_tokens ?? 0), 'output_tokens' => Cast::int($row->output_tokens ?? 0), 'own_key_calls' => Cast::int($row->own_key_calls ?? 0)])->all()),
        ];

        foreach ($this->reporters->all() as $key => $reporter) {
            $result[$key] = $reporter->top($workspaceId, $since, 5);
        }

        return $result;
    }

    /**
     * Get the workflows whose steps spent the most credits.
     *
     * @return list<array{id: string, name: string, credits: int, count: int}>
     */
    private function topWorkflows(string $workspaceId, CarbonImmutable $since): array
    {
        return array_values(DB::table('credit_transactions')->join('node_runs', 'node_runs.id', '=', 'credit_transactions.source_id')->join('runs', 'runs.id', '=', 'node_runs.run_id')->join('workflows', 'workflows.id', '=', 'runs.workflow_id')
            ->where('credit_transactions.workspace_id', $workspaceId)->where('credit_transactions.source_type', 'node_run')->where('credit_transactions.created_at', '>=', $since)
            ->selectRaw('workflows.id as id, workflows.name as name, sum(credit_transactions.credits) as credits, count(distinct runs.id) as runs')
            ->groupBy('workflows.id', 'workflows.name')->orderByDesc('credits')->limit(5)->get()
            ->map(fn (object $row): array => ['id' => Cast::string($row->id ?? ''), 'name' => Cast::string($row->name ?? ''), 'credits' => Cast::int($row->credits ?? 0), 'count' => Cast::int($row->runs ?? 0)])->all());
    }

    /**
     * Get one row per day from the first to today, filled by a callback.
     *
     * @param  callable(string): array<string, mixed>  $row
     *
     * @return list<array<string, mixed>>
     */
    private function series(CarbonImmutable $since, int $days, callable $row): array
    {
        $series = [];

        for ($i = 0; $i < $days; $i++) {
            $series[] = $row($since->addDays($i)->toDateString());
        }

        return $series;
    }
}
