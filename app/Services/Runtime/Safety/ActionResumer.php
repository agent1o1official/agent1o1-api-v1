<?php

declare(strict_types=1);

namespace App\Services\Runtime\Safety;

use App\Contracts\Runtime\AsksPerson;
use App\Contracts\Runtime\DecidesInBackground;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Jobs\Runtime\RunDecidedCallJob;
use App\Models\Approvals\Approval;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Throwable;

/**
 * Settle the calls a paused turn was waiting on: record each decision, and once none is left, run the approved calls once and tell the model the outcomes in a new turn.
 *
 * For a host that decides in the background, each call is run and reported on its own as soon as it is decided.
 */
final readonly class ActionResumer
{
    private const int RESULT_CHARS = 4000;

    private const int RESUME_LOCK_SECONDS = 300;

    public function __construct(
        private SessionHosts $hosts,
        private ToolRegistry $tools,
        private TurnLoop $loop,
    ) {}

    /** Record a decided approval on its call; get the turn when it no longer waits on anything. */
    public function decide(Approval $approval): ?Turn
    {
        $call = $approval->subject;

        if (! $call instanceof ToolCall || $call->status !== ToolCallStatus::AwaitingApproval) {
            return null;
        }

        $status = match ($approval->status) {
            ApprovalStatus::Approved => ToolCallStatus::Approved,
            ApprovalStatus::Rejected => ToolCallStatus::Rejected,
            ApprovalStatus::Expired, ApprovalStatus::Withdrawn => ToolCallStatus::Expired,
            ApprovalStatus::Pending => null,
        };

        if ($status === null || ToolCall::query()->whereKey($call->id)->where('status', ToolCallStatus::AwaitingApproval)->update(['status' => $status, 'updated_at' => now()]) !== 1) {
            return null;
        }

        if ($status === ToolCallStatus::Approved && $approval->edited_arguments !== null) {
            $call->update(['arguments' => [...$call->arguments ?? [], ...$approval->edited_arguments]]);
        }

        $turn = $call->turn;

        if ($turn->status !== TurnStatus::AwaitingApproval && $this->hosts->for($turn->session) instanceof DecidesInBackground) {
            dispatch(new RunDecidedCallJob($call->id));

            return null;
        }

        return $turn->status === TurnStatus::AwaitingApproval && ! $turn->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->exists() ? $turn : null;
    }

    /** Run or close one decided call of a turn that already finished, and report it to the model in a new turn. */
    public function runDecided(ToolCall $call): void
    {
        if (! in_array($call->status, [ToolCallStatus::Approved, ToolCallStatus::Rejected, ToolCallStatus::Expired], true) || $call->finished_at !== null) {
            return;
        }

        $turn = $call->turn;
        $host = $this->hosts->for($turn->session);
        $tool = null;

        foreach ($this->tools->forTurn($turn, $host) as $candidate) {
            if (ToolNameResolver::resolve($candidate) === $call->tool) {
                $tool = $candidate;
            }
        }

        $line = $this->settle($call, $tool);

        $this->loop->sendDecisions($turn->session, "A decision came in on an action you asked to take earlier:\n{$line}\nTell the person briefly what happened and carry on.", $turn->run_id);
    }

    /** Run the approved calls of a paused turn and continue the conversation with the outcomes. */
    public function resume(Turn $turn): void
    {
        // A turn can be resumed from two places at once (the last decision and the turn settling), and an approved action must run only once.
        $lock = Cache::lock("runtime-resume:{$turn->id}", self::RESUME_LOCK_SECONDS);

        if (! $lock->get()) {
            return;
        }

        try {
            $this->resumeClaimed($turn->refresh());
        } finally {
            $lock->release();
        }
    }

    /** Close a paused turn whose resume was lost: nothing is run again, since an approved action may already have happened. */
    public function closeInterrupted(Turn $turn): bool
    {
        $lock = Cache::lock("runtime-resume:{$turn->id}", self::RESUME_LOCK_SECONDS);

        if (! $lock->get()) {
            return false;
        }

        try {
            $turn->refresh();

            if ($turn->status !== TurnStatus::AwaitingApproval) {
                return false;
            }

            $turn->toolCalls()->where('status', ToolCallStatus::Approved)->update(['status' => ToolCallStatus::Failed, 'result' => 'The action was interrupted.', 'finished_at' => now(), 'updated_at' => now()]);
            $lines = $turn->toolCalls()->whereNotNull('approval_id')->oldest()->get()
                ->map(fn (ToolCall $call): string => "- {$call->tool} ({$call->tool_call_id}): ".match ($call->status) {
                    ToolCallStatus::Succeeded => 'approved and done',
                    ToolCallStatus::Rejected => 'rejected',
                    ToolCallStatus::Expired => 'not decided in time, so it did not run',
                    default => 'approved, but interrupted, so it may or may not have happened; check before trying again',
                })
                ->implode("\n");

            $this->loop->continueAfterDecisions($turn, "Decisions on the actions you asked to take:\n{$lines}\nTell the person briefly what happened and carry on.");

            return true;
        } finally {
            $lock->release();
        }
    }

    /** Run the approved calls of a paused turn this resumer holds, and continue the conversation. */
    private function resumeClaimed(Turn $turn): void
    {
        if ($turn->status !== TurnStatus::AwaitingApproval || $turn->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->exists()) {
            return;
        }

        $host = $this->hosts->for($turn->session);
        $available = [];

        foreach ($this->tools->forTurn($turn, $host) as $tool) {
            $available[ToolNameResolver::resolve($tool)] = $tool;
        }

        $lines = [];

        foreach ($turn->toolCalls()->whereIn('status', [ToolCallStatus::Approved, ToolCallStatus::Rejected, ToolCallStatus::Expired])->oldest()->get() as $call) {
            $lines[] = $this->settle($call, $available[$call->tool] ?? null);
        }

        $this->loop->continueAfterDecisions($turn, "Decisions on the actions you asked to take:\n".implode("\n", $lines)."\nTell the person briefly what happened and carry on.");
    }

    /** Run or close one decided call, getting the line that reports it. */
    private function settle(ToolCall $call, ?Tool $tool): string
    {
        $note = $call->approval?->decision_note;

        if ($call->status !== ToolCallStatus::Approved) {
            $call->forceFill(['finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): ".($call->status === ToolCallStatus::Rejected ? 'rejected' : 'not decided in time, so it did not run').($note !== null ? ". Their note: {$note}" : '');
        }

        if (! $tool instanceof Tool) {
            $call->forceFill(['status' => ToolCallStatus::Failed, 'result' => 'This tool is no longer available.', 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): approved, but the tool is no longer available, so it did not run.";
        }

        if ($tool instanceof AsksPerson) {
            $answer = $tool->answered($call->arguments ?? [], $call->approval->decision_inputs ?? []);
            $call->forceFill(['status' => ToolCallStatus::Succeeded, 'result' => $answer, 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): they answered:\n{$answer}";
        }

        $edited = $call->approval?->edited_arguments;

        try {
            $result = (string) $tool->handle(new Request($call->arguments ?? [], $call->tool_call_id));
            $call->forceFill(['status' => ToolCallStatus::Succeeded, 'result' => $result, 'started_at' => now(), 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): approved and done.".($edited !== null ? ' They changed it first to: '.json_encode($edited, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).'.' : '').($note !== null ? " Their note: {$note}." : '')."\n".UntrustedContent::wrap("tool_result:{$call->tool}", Str::limit($result, self::RESULT_CHARS));
        } catch (Throwable $exception) {
            report($exception);
            $call->forceFill(['status' => ToolCallStatus::Failed, 'result' => 'The action failed.', 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): approved, but it failed when it ran.";
        }
    }
}
