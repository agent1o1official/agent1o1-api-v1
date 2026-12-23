<?php

declare(strict_types=1);

namespace App\Services\Workflows\Usage;

use App\Enums\Billing\CreditGrantSource;
use App\Enums\Runs\RunStatus;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\CreditTransaction;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Ai\Usage\UsageLabels;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Diagnostics\NodeTester;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * A workspace's own view of its work and spending: how runs went, where credits went by day and by kind of work, which workflows and agents spent most, and which models did the work.
 *
 * Only credits and counts: what a model costs the platform is never shown.
 */
final readonly class WorkspaceUsage
{
    public function __construct(private CreditUseReporters $reporters, private UsageLabels $labels) {}

    /**
     * Get run totals, a daily series and the busiest workflows over the last days, for one workflow when given.
     *
     * Only top-level runs count, and never a test of a single step.
     *
     * @return array<string, mixed>
     */
    public function runStats(string $workspaceId, int $days, ?string $workflowId): array
    {
        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $all = fn (): Builder => Run::query()->where('workspace_id', $workspaceId)->whereNull('parent_run_id')->where(fn (Builder $query): Builder => $query->whereNull('trigger_type')->orWhere('trigger_type', '!=', NodeTester::TRIGGER_TYPE));
        $runs = fn (): Builder => $all()->where('created_at', '>=', $since)->when($workflowId !== null, fn (Builder $query): Builder => $query->where('workflow_id', $workflowId));
        $byStatus = array_fill_keys(array_map(fn (RunStatus $status): string => $status->value, RunStatus::cases()), 0);

        foreach ($runs()->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->get() as $row) {
            $byStatus[Cast::string($row->status ?? '')] = Cast::int($row->total ?? 0);
        }

        $completed = $byStatus[RunStatus::Completed->value];
        $failed = $byStatus[RunStatus::Failed->value];
        $cancelled = $byStatus[RunStatus::Cancelled->value];
        $finished = $completed + $failed + $cancelled;
        $daily = [];
        $durations = [];

        foreach ($runs()->select(['created_at', 'status', 'started_at', 'finished_at'])->cursor() as $run) {
            $day = $run->created_at?->toDateString() ?? '';
            $daily[$day] ??= ['runs' => 0, 'completed' => 0, 'failed' => 0];
            $daily[$day]['runs']++;
            $daily[$day]['completed'] += $run->status === RunStatus::Completed ? 1 : 0;
            $daily[$day]['failed'] += $run->status === RunStatus::Failed ? 1 : 0;

            if ($run->status->isTerminal() && ($duration = $run->durationMs()) !== null) {
                $durations[] = $duration;
            }
        }

        $inFlight = array_fill_keys(array_map(fn (RunStatus $status): string => $status->value, RunStatus::inFlight()), 0);

        foreach ($all()->whereIn('status', RunStatus::inFlight())->selectRaw('status, count(*) as total')->groupBy('status')->toBase()->get() as $row) {
            $inFlight[Cast::string($row->status ?? '')] = Cast::int($row->total ?? 0);
        }

        $top = $runs()->whereNotNull('workflow_id')->selectRaw('workflow_id, count(*) as runs, sum(case when status = ? then 1 else 0 end) as failed', [RunStatus::Failed->value])->groupBy('workflow_id')->orderByDesc('runs')->limit(5)->toBase()->get();
        $names = Workflow::withTrashed()->whereIn('id', $top->map(fn (object $row): string => Cast::string($row->workflow_id ?? ''))->all())->pluck('name', 'id');

        return [
            'days' => $days,
            'window' => ['starts_at' => $since->toIso8601String(), 'ends_at' => CarbonImmutable::now()->toIso8601String()],
            'workflow_id' => $workflowId,
            'totals' => [
                'runs' => array_sum($byStatus),
                'completed' => $completed,
                'failed' => $failed,
                'cancelled' => $cancelled,
                'by_status' => $byStatus,
                'success_rate' => $finished === 0 ? null : round($completed / $finished, 4),
                'avg_duration_ms' => $durations === [] ? null : (int) round(array_sum($durations) / count($durations)),
            ],
            'in_flight' => array_sum($inFlight),
            'in_flight_by_status' => $inFlight,
            'series' => $this->series($since, $days, fn (string $day): array => ['date' => $day, ...($daily[$day] ?? ['runs' => 0, 'completed' => 0, 'failed' => 0])]),
            'top_workflows' => array_values($top->map(fn (object $row): array => ['id' => Cast::string($row->workflow_id ?? ''), 'name' => $names[Cast::string($row->workflow_id ?? '')] ?? null, 'runs' => Cast::int($row->runs ?? 0), 'failed' => Cast::int($row->failed ?? 0)])->all()),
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
        $topups = [];

        foreach ($spent()->select(['created_at', 'credits'])->cursor() as $charge) {
            $day = $charge->created_at?->toDateString() ?? '';
            $daily[$day] = ($daily[$day] ?? 0) + Cast::int($charge->getAttribute('credits'));
        }

        foreach ($this->topupDraws($workspaceId, $since) as $day => $credits) {
            $topups[$day] = $credits;
        }

        $result = [
            'days' => $days,
            'window' => ['starts_at' => $since->toIso8601String(), 'ends_at' => CarbonImmutable::now()->toIso8601String()],
            'total_credits' => (int) $spent()->sum('credits'),
            'topup_credits' => array_sum($topups),
            'series' => $this->series($since, $days, fn (string $day): array => ['date' => $day, 'credits' => $daily[$day] ?? 0, 'topup_credits' => $topups[$day] ?? 0]),
            'by_kind' => array_values($spent()->selectRaw('source_type, count(*) as charges, sum(credits) as credits')->groupBy('source_type')->orderByDesc('credits')->toBase()->get()
                ->map(fn (object $row): array => ['kind' => Cast::string($row->source_type ?? ''), 'charges' => Cast::int($row->charges ?? 0), 'credits' => Cast::int($row->credits ?? 0)])->all()),
            'top_workflows' => $this->topWorkflows($workspaceId, $since),
            'models' => $this->labels->group(ModelUsageDaily::query()->where('workspace_id', $workspaceId)->where('date', '>=', $since->toDateString())
                ->selectRaw('provider, model, own_key, sum(calls) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens')
                ->groupBy('provider', 'model', 'own_key')->orderByDesc('calls')->limit(40)->toBase()->get()->all(), ['calls', 'input_tokens', 'output_tokens']),
        ];

        foreach ($this->reporters->all() as $key => $reporter) {
            $result[$key] = $reporter->top($workspaceId, $since, 5);
        }

        return $result;
    }

    /**
     * Get the credits drawn from bought top-ups each day.
     *
     * @return array<string, int>
     */
    private function topupDraws(string $workspaceId, CarbonImmutable $since): array
    {
        $days = [];
        $draws = DB::table('credit_grant_allocations')->join('credit_transactions', 'credit_transactions.id', '=', 'credit_grant_allocations.credit_transaction_id')->join('credit_grants', 'credit_grants.id', '=', 'credit_grant_allocations.credit_grant_id')
            ->where('credit_transactions.workspace_id', $workspaceId)->where('credit_transactions.created_at', '>=', $since)->where('credit_grants.source', CreditGrantSource::Topup->value)
            ->get(['credit_transactions.created_at as created_at', 'credit_grant_allocations.credits as credits']);

        foreach ($draws as $draw) {
            $day = CarbonImmutable::parse(Cast::string($draw->created_at ?? 'now'))->toDateString();
            $days[$day] = ($days[$day] ?? 0) + Cast::int($draw->credits ?? 0);
        }

        return $days;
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
     * Get the members whose runs and chats spent the most credits. A run a trigger started counts for whoever set the trigger up; work nobody started, such as a visitor's chat, is left out.
     *
     * @return list<array{id: string, name: string, credits: int, count: int}>
     */
    public function topMembers(string $workspaceId, int $days, int $limit = 5): array
    {
        $since = CarbonImmutable::now()->subDays($days - 1)->startOfDay();
        $chargedTo = fn (string $table, string $type): Closure => fn (JoinClause $join): JoinClause => $join->on("{$table}.id", '=', 'credit_transactions.source_id')->where('credit_transactions.source_type', $type);

        return array_values(DB::table('credit_transactions')
            ->leftJoin('node_runs', $chargedTo('node_runs', 'node_run'))->leftJoin('runs', 'runs.id', '=', 'node_runs.run_id')
            ->leftJoin('runtime_turns', $chargedTo('runtime_turns', 'runtime_turn'))->leftJoin('runtime_messages', $chargedTo('runtime_messages', 'runtime_message'))
            ->leftJoin('runtime_sessions', 'runtime_sessions.id', '=', DB::raw('coalesce(runtime_turns.session_id, runtime_messages.session_id)'))
            ->join('users', 'users.id', '=', DB::raw('coalesce(runs.triggered_by, runtime_sessions.user_id)'))
            ->where('credit_transactions.workspace_id', $workspaceId)->where('credit_transactions.created_at', '>=', $since)
            ->selectRaw('users.id as id, users.name as name, sum(credit_transactions.credits) as credits, count(*) as charges')
            ->groupBy('users.id', 'users.name')->orderByDesc('credits')->limit($limit)->get()
            ->map(fn (object $row): array => ['id' => Cast::string($row->id ?? ''), 'name' => Cast::string($row->name ?? ''), 'credits' => Cast::int($row->credits ?? 0), 'count' => Cast::int($row->charges ?? 0)])->all());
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
