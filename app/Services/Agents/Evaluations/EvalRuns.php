<?php

declare(strict_types=1);

namespace App\Services\Agents\Evaluations;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Actions\Notifications\SendNotification;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\EvalResultStatus;
use App\Enums\Agents\EvalRunStatus;
use App\Enums\Agents\EvalRunTrigger;
use App\Enums\Runtime\TurnStatus;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\AgentEvalCase;
use App\Models\Agents\AgentEvalResult;
use App\Models\Agents\AgentEvalRun;
use App\Models\Agents\AgentEvalSuite;
use App\Models\Agents\AgentVersion;
use App\Models\Auth\User;
use App\Models\Runtime\Message;
use App\Models\Runtime\Turn;
use App\Notifications\Agents\AgentEvalRegressed;
use App\Services\Agents\AgentHost;
use App\Services\Ai\Calls\FailureMessage;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Run a suite against an agent version or its draft, and grade it.
 *
 * Each case is a fresh conversation, so cases can't affect each other, and
 * runs for real except that nothing outside changes: actions are refused and
 * recorded, reads run, memory is untouched. A case is graded when its turn
 * finishes; the run completes when the last case is graded, and is marked
 * regressed when it passes a smaller share than the suite's last completed
 * run, which those who manage agents hear about when no one started it by hand.
 */
final readonly class EvalRuns
{
    public function __construct(
        private StartAgentConversation $start,
        private SendAgentMessage $send,
        private EvalGrader $grader,
        private AgentHost $host,
        private SendNotification $notify,
    ) {}

    /** Start a run: one conversation per case, each sent its input. */
    public function start(AgentEvalSuite $suite, ?User $user, EvalRunTrigger $trigger = EvalRunTrigger::Manual, ?AgentVersion $version = null): AgentEvalRun
    {
        $cases = $suite->cases()->get();
        $run = AgentEvalRun::query()->create([
            'workspace_id' => $suite->workspace_id,
            'suite_id' => $suite->id,
            'agent_id' => $suite->agent_id,
            'agent_version_id' => $version?->id,
            'trigger' => $trigger,
            'total' => $cases->count(),
            'triggered_by' => $user?->id,
            'started_at' => now(),
        ]);

        if ($cases->isEmpty()) {
            $this->finish($run);

            return $run->refresh();
        }

        $results = $cases->map(fn (AgentEvalCase $case): AgentEvalResult => $run->results()->create([
            'case_id' => $case->id,
            'case_name' => $case->name,
            'case_input' => $case->input,
            'case_assertions' => $this->assertions($case),
        ]));

        foreach ($results as $result) {
            $this->startCase($run, $result, $user, $version);
        }

        return $run->refresh();
    }

    /** Grade the case a finished eval turn answered, then finish the run if it was the last. */
    public function gradeTurn(Turn $turn): void
    {
        $result = AgentEvalResult::query()->with(['run.workspace', 'case', 'conversation.runtimeSession'])->where('conversation_id', $turn->session->host_id)->first();

        if (! $result instanceof AgentEvalResult || $result->status->isSettled()) {
            return;
        }

        if ($turn->status !== TurnStatus::Completed) {
            $result->update(['status' => EvalResultStatus::Errored, 'error' => $turn->error ?? 'The agent did not answer.']);
            $this->settle($result->run);

            return;
        }

        $answer = Cast::string(Message::query()->whereKey($turn->reply_message_id)->value('content'));
        $toolCalls = $this->toolCalls($turn);
        $graded = $this->grader->grade($result->run, $this->host->model($turn->session), Cast::string($result->case_input ?? $result->case->input), $answer, $toolCalls, $result->case_assertions ?? $this->assertions($result->case));
        $passed = $graded !== [] && array_all($graded, fn (array $assertion): bool => $assertion['passed']);

        $result->update(['status' => $passed ? EvalResultStatus::Passed : EvalResultStatus::Failed, 'output' => $answer, 'tool_calls' => $toolCalls, 'assertions' => $graded]);
        $this->settle($result->run);
    }

    /** Record an error for the case a turn answered, when grading it failed outside the grader. */
    public function errorTurn(string $turnId, string $error): void
    {
        $turn = Turn::query()->with('session')->find($turnId);
        $result = $turn instanceof Turn ? AgentEvalResult::query()->with('run')->where('conversation_id', $turn->session->host_id)->first() : null;

        if (! $result instanceof AgentEvalResult || $result->status->isSettled()) {
            return;
        }

        $result->update(['status' => EvalResultStatus::Errored, 'error' => $error]);
        $this->settle($result->run);
    }

    /** Record an error for cases still running since before a time, finish their runs, and get how many cases failed. */
    public function failStuck(CarbonInterface $before): int
    {
        $stuck = AgentEvalResult::query()->with('run')->where('status', EvalResultStatus::Running)->where('updated_at', '<', $before)->get();

        foreach ($stuck as $result) {
            $result->update(['status' => EvalResultStatus::Errored, 'error' => 'The case never finished.']);
        }

        AgentEvalRun::query()->where('status', EvalRunStatus::Running)->where('started_at', '<', $before)->each(fn (AgentEvalRun $run) => $this->settle($run));

        return $stuck->count();
    }

    /** Finish the run once every case is graded. */
    public function settle(AgentEvalRun $run): void
    {
        if ($run->results()->where('status', EvalResultStatus::Running)->exists() || $run->results()->count() < $run->total) {
            return;
        }

        $this->finish($run);
    }

    /** Start one case, recording an error for it when it can't start. */
    private function startCase(AgentEvalRun $run, AgentEvalResult $result, ?User $user, ?AgentVersion $version): void
    {
        try {
            $conversation = $this->start->handle($run->agent, $user, ConversationSource::Eval, onDraft: ! $version instanceof AgentVersion, title: 'Eval: '.Cast::string($result->case_name), version: $version);
            $result->update(['conversation_id' => $conversation->id]);
            $this->send->handle($conversation, Cast::string($result->case_input));
        } catch (Throwable $e) {
            report($e);
            $result->update(['status' => EvalResultStatus::Errored, 'error' => FailureMessage::for($e)]);
            $this->settle($run);
        }
    }

    /** Count the results, compare with the last completed run, and tell people of a regression nobody started by hand. */
    private function finish(AgentEvalRun $run): void
    {
        $claimed = DB::transaction(function () use ($run): bool {
            $locked = AgentEvalRun::query()->lockForUpdate()->find($run->id);

            if (! $locked instanceof AgentEvalRun || $locked->status !== EvalRunStatus::Running) {
                return false;
            }

            $passed = $locked->results()->where('status', EvalResultStatus::Passed)->count();
            $previous = AgentEvalRun::query()->where('suite_id', $locked->suite_id)->whereKeyNot($locked->id)->where('status', EvalRunStatus::Completed)->latest('finished_at')->first();
            $rate = $locked->total === 0 ? 0.0 : $passed / $locked->total;

            $locked->update([
                'status' => EvalRunStatus::Completed,
                'passed' => $passed,
                'failed' => $locked->total - $passed,
                'regressed' => $previous instanceof AgentEvalRun && $rate < $previous->passRate(),
                'finished_at' => now(),
            ]);

            return true;
        });

        $run->refresh();

        if ($claimed && $run->regressed && $run->trigger !== EvalRunTrigger::Manual) {
            $managers = $run->workspace->members()->with('user')->get()->map->user->filter(fn (?User $user): bool => $user instanceof User && $run->workspace->allows($user, Permission::AgentManage));
            $this->notify->handle($managers->values(), new AgentEvalRegressed($run->load(['suite', 'agent', 'version'])));
        }
    }

    /**
     * Get the names of the tools the turn reached for, run or refused.
     *
     * @return list<string>
     */
    private function toolCalls(Turn $turn): array
    {
        $names = [];

        foreach (Message::query()->where('turn_id', $turn->id)->whereNotNull('tool_calls')->pluck('tool_calls') as $calls) {
            foreach (Cast::rows(is_array($calls) ? $calls : []) as $call) {
                $names[] = Cast::string($call['name'] ?? '');
            }
        }

        return array_values(array_unique(array_filter($names)));
    }

    /**
     * Get a case's expectations, well formed.
     *
     * @return list<array{type: string, value: string}>
     */
    private function assertions(AgentEvalCase $case): array
    {
        return array_map(fn (array $assertion): array => ['type' => Cast::string($assertion['type'] ?? ''), 'value' => Cast::string($assertion['value'] ?? '')], Cast::rows($case->assertions));
    }
}
