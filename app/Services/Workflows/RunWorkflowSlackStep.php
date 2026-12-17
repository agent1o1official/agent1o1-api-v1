<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Actions\Workflows\StartWorkflowRun;
use App\Contracts\Channels\SlackStepHandler;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Channels\SlackStepRefused;
use App\Models\Auth\User;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use JsonException;
use Throwable;

/**
 * The `run_workflow` step in Slack's Workflow Builder: run a published workflow of the account's workspace with a JSON object as input.
 *
 * Only a workflow whose managers allowed Slack runs, and only for the person
 * in the step's "Asked by" input, matched to a member who may run workflows.
 * A run that already finished is reported at once.
 */
final readonly class RunWorkflowSlackStep implements SlackStepHandler
{
    public function __construct(
        private SlackDriver $slack,
        private StartWorkflowRun $startRun,
        private SlackStepResults $results,
    ) {}

    /** Get the step's callback id. */
    public function callbackId(): string
    {
        return 'run_workflow';
    }

    /** Start the run. */
    public function start(SlackWorkflowStep $step): void
    {
        $inputs = $step->inputs ?? [];
        $account = $step->account;
        $member = $this->slack->memberFor($account, Cast::string($inputs['asked_by'] ?? null));

        if (! $member instanceof User || ! ($account->workspace->roleOf($member)?->has(Permission::WorkflowTrigger) ?? false)) {
            throw new SlackStepRefused('The person in "Asked by" must be a member of the workspace who can run workflows, with the same email in Slack.');
        }

        $id = Cast::string($inputs['workflow_id'] ?? null);
        $workflow = Str::isUuid($id) ? Workflow::query()->whereKey($id)->where('workspace_id', $account->workspace_id)->first() : null;

        if (! $workflow instanceof Workflow || ! $workflow->allow_slack_runs) {
            throw new SlackStepRefused('There is no workflow with that id that may run from Slack. Turn on "Allow running from Slack" on the workflow first.');
        }

        try {
            $input = trim(Cast::string($inputs['input'] ?? null));
            $decoded = $input === '' ? [] : json_decode($input, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new SlackStepRefused('The input must be a JSON object, like {"email": "sam@example.com"}.');
        }

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new SlackStepRefused('The input must be a JSON object, like {"email": "sam@example.com"}.');
        }

        try {
            /** @var array<string, mixed> $decoded */
            $run = $this->startRun->handle($workflow, $decoded, $member, 'slack');
        } catch (Throwable $exception) {
            throw new SlackStepRefused($exception->getMessage(), previous: $exception);
        }

        $step->forceFill(['run_id' => $run->id])->save();
        $this->results->settle($run->refresh());
    }

    /**
     * Hand Slack the run's status, its output as JSON and a link to it.
     *
     * @return array<string, string>
     */
    public function outputs(SlackWorkflowStep $step, Run $run): array
    {
        return [
            'status' => $run->status->value,
            'output' => json_encode($run->output ?? [], JSON_UNESCAPED_SLASHES) ?: '{}',
            'run_link' => rtrim(config()->string('app.frontend_url'), '/')."/{$run->workspace_id}/runs/{$run->id}",
        ];
    }
}
