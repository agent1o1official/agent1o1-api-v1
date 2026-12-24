<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Actions\Runs\CancelRun;
use App\Actions\Workflows\RetryWorkflowRun;
use App\Enums\Runs\RunStatus;
use App\Models\Admin\SuperAdmin;
use App\Models\Runs\Run;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;

/** Retry or cancel any workspace's run through the product's own actions, so their rules hold; the audit log names the super admin. */
final readonly class RunModeration
{
    public function __construct(private RetryWorkflowRun $retry, private CancelRun $cancel, private AdminAudit $audit) {}

    /** Start a finished run again as a new run. */
    public function retry(SuperAdmin $actor, Run $run, string $reason): Run
    {
        $retried = $this->retry->handle($run);
        $this->audit->record($actor, 'runs.retried', $run, null, ['new_run_id' => $retried->id], $reason);

        return $retried;
    }

    /** Cancel a run that is still going. */
    public function cancel(SuperAdmin $actor, Run $run, string $reason): Run
    {
        $previous = $run->status->value;
        $cancelled = $this->cancel->handle($run);
        $this->audit->record($actor, 'runs.cancelled', $run, ['status' => $previous], ['status' => $cancelled->status->value], $reason);

        return $cancelled;
    }

    /**
     * Get the most common failure messages of the last days.
     *
     * @return list<array{message: string, total: int, workspaces: int}>
     */
    public function failureSummary(int $days): array
    {
        $rows = Run::query()->where('status', RunStatus::Failed)->whereNotNull('error')->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('substr(error, 1, 160) as message, count(*) as total, count(distinct workspace_id) as workspaces')
            ->groupByRaw('substr(error, 1, 160)')->orderByDesc('total')->limit(20)->toBase()->get();

        return array_values($rows->map(fn (object $row): array => ['message' => Cast::string($row->message ?? ''), 'total' => Cast::int($row->total ?? 0), 'workspaces' => Cast::int($row->workspaces ?? 0)])->all());
    }
}
