<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Pages\PageLimitReached;
use App\Exceptions\Workflows\WorkflowNotPublished;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageSubmission;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starting a run from a page, and reading back what the page may show of it.
 *
 * A submission is checked against the Playbook's inputs, so a page can't
 * start a run the Playbook would refuse. Its result is cut down to the
 * outputs the page shows: a visitor never gets other values, steps or errors.
 * A visitor's run goes as whoever published the page, as a trigger runs as
 * its creator; once they have left the workspace, it goes as its owner.
 */
final readonly class PageSubmissions
{
    public function __construct(
        private WorkflowInterface $interface,
        private StartWorkflowRun $start,
    ) {}

    /**
     * Start a run, getting the submission and the secret that reads its result.
     *
     * @param  array<string, mixed>  $input
     *
     * @return array{0: PageSubmission, 1: string}
     *
     * @throws ValidationException
     * @throws PageLimitReached
     * @throws WorkflowNotPublished
     * @throws InsufficientCredits
     */
    public function submit(Page $page, array $input, ?User $user, ?string $visitorHash = null, bool $test = false, string $variant = 'a'): array
    {
        $workflow = $page->workflow;
        abort_if(! $workflow instanceof Workflow || $workflow->trashed(), 404, 'This page is not available.');

        if (! $test) {
            $this->assertUnderDailyLimit($page);
        }

        $labels = [];

        foreach ($this->interface->describe($workflow)['fields'] as $field) {
            $labels["input.{$field['key']}"] = $field['label'] !== '' ? $field['label'] : $field['key'];
        }

        $validated = Validator::make(['input' => $input], ['input' => ['nullable', 'array'], ...$this->interface->rules($workflow)], [], $labels)->validate();
        $input = $this->interface->applyDefaults($workflow, Cast::array($validated['input'] ?? []));
        $run = $this->start->handle($workflow, $input, $user ?? $page->actingUser(), 'page');
        $secret = Str::random(40);

        $submission = $page->submissions()->create([
            'workspace_id' => $page->workspace_id,
            'run_id' => $run->id,
            'user_id' => $user?->id,
            'visitor_hash' => $visitorHash,
            'secret_hash' => hash('sha256', $secret),
            'is_test' => $test,
            'variant' => $variant === 'b' ? 'b' : 'a',
            'input' => $input,
        ]);

        return [$submission->setRelation('run', $run), $secret];
    }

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
        $output = $run->output ?? [];
        $outputs = [];

        if ($run instanceof Run && $run->status === RunStatus::Completed) {
            foreach (PageSchema::shownOutputs($content) as $name) {
                if (array_key_exists($name, $output)) {
                    $outputs[$name] = $output[$name];
                }
            }
        }

        $result = [
            'id' => $submission->id,
            'state' => $state,
            'outputs' => (object) $outputs,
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

    /** Get the run's state as a page shows it. */
    private function state(?Run $run): string
    {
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

    /**
     * Refuse a run past the page's daily limit.
     *
     * @throws PageLimitReached
     */
    private function assertUnderDailyLimit(Page $page): void
    {
        if ($page->max_runs_per_day === null) {
            return;
        }

        $used = $page->submissions()->where('is_test', false)->where('created_at', '>=', now()->subDay())->count();

        if ($used >= $page->max_runs_per_day) {
            throw new PageLimitReached('This page has reached its limit for today. Try again tomorrow.');
        }
    }
}
