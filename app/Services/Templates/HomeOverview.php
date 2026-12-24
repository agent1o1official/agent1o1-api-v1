<?php

declare(strict_types=1);

namespace App\Services\Templates;

use App\Enums\Approvals\ApprovalSource;
use App\Models\Agents\Agent;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Billing\CreditTransaction;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Runs\RunOwners;
use App\Services\Workflows\Diagnostics\NodeTester;
use App\Services\Workflows\Usage\WorkspaceUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The whole home screen in one read: runs over a window, what is waiting, credits, counts, the getting-started checklist and the latest runs.
 *
 * What is waiting and the counts are not limited to the window: a run stuck
 * since last week and an approval nobody answered are what a home screen is for.
 */
final readonly class HomeOverview
{
    private const int RECENT_RUNS = 5;

    /**
     * Create a new service instance.
     */
    public function __construct(private WorkspaceUsage $usage, private GettingStarted $gettingStarted, private CreditWallet $wallet, private UsagePeriods $periods, private RunOwners $owners) {}

    /**
     * Get the overview for a member, over the last days, with the credit balance when they may see billing.
     *
     * @return array{days: int, window: mixed, runs: mixed, in_flight: mixed, in_flight_by_status: mixed, pending_approvals: int, pending_agent_actions: int, credits: ?array{available: int, used_this_period: int, limit_this_period: int, period_starts_at: string, period_ends_at: string, window_credits: int}, counts: array{workflows: int, agents: int, active_triggers: int, members: int}, getting_started: array<string, mixed>}
     */
    public function for(Workspace $workspace, User $user, int $days, bool $withCredits): array
    {
        $stats = $this->usage->runStats($workspace->id, $days, null);
        $pending = Approval::query()->where('workspace_id', $workspace->id)->pending();

        return [
            'days' => $days,
            'window' => $stats['window'],
            'runs' => $stats['totals'],
            'in_flight' => $stats['in_flight'],
            'in_flight_by_status' => $stats['in_flight_by_status'],
            'pending_approvals' => (clone $pending)->where('source', ApprovalSource::WorkflowStep)->count(),
            'pending_agent_actions' => (clone $pending)->whereIn('source', [ApprovalSource::AgentAction, ApprovalSource::OrbAction])->count(),
            'credits' => $withCredits ? $this->credits($workspace, $days) : null,
            'counts' => [
                'workflows' => Workflow::query()->where('workspace_id', $workspace->id)->visible()->count(),
                'agents' => Agent::query()->where('workspace_id', $workspace->id)->count(),
                'active_triggers' => Trigger::query()->where('workspace_id', $workspace->id)->where('is_active', true)->count(),
                'members' => $workspace->members()->count(),
            ],
            'getting_started' => $this->gettingStarted->for($workspace, $user),
        ];
    }

    /**
     * Get the balance, what the current billing period used of its allowance, and what the window spent.
     *
     * @return array{available: int, used_this_period: int, limit_this_period: int, period_starts_at: string, period_ends_at: string, window_credits: int}
     */
    private function credits(Workspace $workspace, int $days): array
    {
        $period = $this->periods->current($workspace);

        return [
            'available' => $this->wallet->balance($workspace),
            'used_this_period' => Cast::int($period->getAttribute('credits_used')),
            'limit_this_period' => Cast::int($period->getAttribute('credits_limit')),
            'period_starts_at' => $period->starts_at->toIso8601String(),
            'period_ends_at' => $period->ends_at->toIso8601String(),
            'window_credits' => (int) CreditTransaction::query()->where('workspace_id', $workspace->id)->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())->sum('credits'),
        ];
    }

    /**
     * Get the latest top-level runs with the names of their workflow and agent, leaving out tests of a single step.
     *
     * @return Collection<int, Run>
     */
    public function recentRuns(Workspace $workspace): Collection
    {
        $runs = Run::query()->where('workspace_id', $workspace->id)->whereNull('parent_run_id')->where(fn (Builder $query): Builder => $query->whereNull('trigger_type')->orWhere('trigger_type', '!=', NodeTester::TRIGGER_TYPE))->with('nodeRuns.creditTransaction')->latest()->latest('id')->limit(self::RECENT_RUNS)->get();
        $owners = $this->owners->of($runs);

        foreach ($runs as $run) {
            $run->setAttribute('owner', $owners[$run->id] ?? null);
        }

        return $runs;
    }
}
