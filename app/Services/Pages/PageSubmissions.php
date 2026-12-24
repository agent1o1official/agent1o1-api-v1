<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Pages\PageSubmission;
use App\Models\Runs\Run;
use App\Models\Workflows\WorkflowVersion;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Engine\RunWaiting;

/**
 * Read back what a page may show of a submission's run.
 *
 * A result is cut down to the outputs the page shows: a visitor never gets
 * other values, steps or errors.
 */
final readonly class PageSubmissions
{
    /**
     * Create a new service instance.
     */
    public function __construct(private RunWaiting $waiting) {}

    /** Determine whether a secret reads a submission's result. */
    public function secretMatches(PageSubmission $submission, ?string $secret): bool
    {
        return $secret !== null && hash_equals(Cast::string($submission->secret_hash), hash('sha256', $secret));
    }

    /**
     * Get what a page shows of a submission's run, against the content it was made on; members also get the run's id and real error.
     *
     * @param  array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>}  $content
     *
     * @return array<string, mixed>
     */
    public function result(PageSubmission $submission, array $content, bool $forMember): array
    {
        $run = $submission->run;
        $state = $this->state($run);
        $result = [
            'id' => $submission->id,
            'state' => $state,
            'outputs' => (object) $this->outputs($submission, $content),
            'progress' => $this->progress($run),
            'error' => $state === 'failed' ? ($forMember && filled($run?->error) ? $run->error : 'The Playbook could not finish. Try again in a moment.') : null,
            'started_at' => $submission->created_at?->toIso8601String(),
            'finished_at' => $run?->finished_at?->toIso8601String(),
        ];

        if ($forMember) {
            $result['run_id'] = $run?->id;
            $result['is_test'] = $submission->is_test;
        }

        return $result;
    }

    /**
     * Get the values of a finished run that the page shows, against the content it was made on.
     *
     * @param  array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>}  $content
     *
     * @return array<string, mixed>
     */
    public function outputs(PageSubmission $submission, array $content): array
    {
        $run = $submission->run;
        $output = $run->output ?? [];
        $outputs = [];

        if ($run instanceof Run && $run->status === RunStatus::Completed) {
            foreach ($submission->output_keys ?? PageSchema::shownOutputs($content) as $name) {
                if (array_key_exists($name, $output)) {
                    $outputs[$name] = $output[$name];
                }
            }
        }

        return $outputs;
    }

    /** Get the run's state as a page shows it. */
    private function state(?Run $run): string
    {
        if ($run instanceof Run && $this->waiting->isWaiting($run)) {
            return 'waiting';
        }

        return match ($run?->status) {
            RunStatus::Completed => 'completed',
            RunStatus::AwaitingApproval, RunStatus::AwaitingCallback => 'waiting',
            RunStatus::Failed, RunStatus::Cancelled, null => 'failed',
            default => 'running',
        };
    }

    /**
     * Get how far along the run is, as counts only: a visitor learns how many steps there are, not what they are.
     *
     * @return array{completed: int, total: int}
     */
    private function progress(?Run $run): array
    {
        if (! $run instanceof Run) {
            return ['completed' => 0, 'total' => 0];
        }

        $version = $run->workflow_version_id === null ? null : WorkflowVersion::query()->find($run->workflow_version_id);
        $total = count($version->graph['nodes'] ?? []);
        $completed = $run->nodeRuns()->whereIn('status', [NodeRunStatus::Completed, NodeRunStatus::Skipped])->count();

        return ['completed' => min($completed, $total), 'total' => $total];
    }
}
