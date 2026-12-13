<?php

declare(strict_types=1);

namespace App\Services\Runtime\Safety;

use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runtime\ToolCallStatus;
use App\Enums\Runtime\TurnStatus;
use App\Models\Approvals\Approval;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Services\Ai\UntrustedContent;
use App\Services\Runtime\Hosts\SessionHosts;
use App\Services\Runtime\Loop\TurnLoop;
use App\Services\Runtime\Tools\ToolRegistry;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Throwable;

/**
 * Settle the calls a paused turn was waiting on: record each decision, and once none is left, run the approved calls once and tell the model the outcomes in a new turn.
 */
final readonly class ActionResumer
{
    private const int RESULT_CHARS = 4000;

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

        $turn = $call->turn;

        return $turn->status === TurnStatus::AwaitingApproval && ! $turn->toolCalls()->where('status', ToolCallStatus::AwaitingApproval)->exists() ? $turn : null;
    }

    /** Run the approved calls of a paused turn and continue the conversation with the outcomes. */
    public function resume(Turn $turn): void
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

        try {
            $result = (string) $tool->handle(new Request($call->arguments ?? [], $call->tool_call_id));
            $call->forceFill(['status' => ToolCallStatus::Succeeded, 'result' => $result, 'started_at' => now(), 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): approved and done.".($note !== null ? " Their note: {$note}." : '')."\n".UntrustedContent::wrap("tool_result:{$call->tool}", Str::limit($result, self::RESULT_CHARS));
        } catch (Throwable $exception) {
            report($exception);
            $call->forceFill(['status' => ToolCallStatus::Failed, 'result' => 'The action failed.', 'finished_at' => now()])->save();

            return "- {$call->tool} ({$call->tool_call_id}): approved, but it failed when it ran.";
        }
    }
}
