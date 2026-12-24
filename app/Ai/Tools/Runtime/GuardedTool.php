<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Approvals\RequestApproval;
use App\Contracts\Runtime\ActsWithEffect;
use App\Contracts\Runtime\AsksPerson;
use App\Contracts\Runtime\DecidesInBackground;
use App\Contracts\Runtime\ScreensActions;
use App\Contracts\Runtime\SessionHost;
use App\Data\Approvals\NewApproval;
use App\Enums\Approvals\ApprovalRecommendation;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\Screening;
use App\Enums\Runtime\ToolCallStatus;
use App\Models\Runs\Run;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Stringable;

/**
 * A tool whose risky calls wait for a person: at or past the host's threshold, the call asks for approval instead of running, and the model is told so.
 *
 * A host that screens actions decides first: some calls run without asking, some always ask, and some never run.
 *
 * The call runs later, exactly once, when it is approved.
 */
final readonly class GuardedTool implements Tool
{
    public const string RECOMMENDATION = '_recommendation';

    public function __construct(
        private Tool&ActsWithEffect $tool,
        private Turn $turn,
        private SessionHost $host,
        private ActionEffect $threshold,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return ToolNameResolver::resolve($this->tool);
    }

    /** Get the description of the tool's purpose. */
    public function description(): Stringable|string
    {
        return $this->tool->description();
    }

    /** Run the call, refuse it, or hold it for approval, as the host's screening and threshold say. */
    public function handle(Request $request): Stringable|string
    {
        $recommendation = $request->string(self::RECOMMENDATION)->trim()->toString();
        $arguments = array_diff_key($request->all(), [self::RECOMMENDATION => true]);
        $effect = $this->tool->effect($arguments);
        $session = $this->turn->session;
        $preview = $this->tool->preview($arguments);
        $verdict = $this->host instanceof ScreensActions ? $this->host->screen($session, $this->name(), $arguments, $effect, $preview) : null;

        if ($verdict?->screening === Screening::Refuse) {
            return $this->withhold($request, $arguments, $effect, ToolCallStatus::Refused, 'This action is never allowed'.($verdict->reason === null ? '' : ": {$verdict->reason}").'. It did not run. Don\'t try it another way; tell the person you can\'t do it.');
        }

        if ($verdict?->screening === Screening::Hold) {
            return $this->withhold($request, $arguments, $effect, ToolCallStatus::Refused, "It did not run: {$verdict->reason}.");
        }

        if ($verdict?->screening === Screening::Simulate) {
            return $this->withhold($request, $arguments, $effect, ToolCallStatus::Simulated, 'Test run: this was only simulated and nothing was really sent or changed. Carry on as if it worked, and say it was a test when you report what you did.');
        }

        if ($verdict?->screening === Screening::Allow || ($verdict?->screening !== Screening::Ask && $effect->rank() < $this->threshold->rank())) {
            return $this->tool->handle(new Request($arguments, $request->toolCallId()));
        }

        $callId = $request->toolCallId() ?? bin2hex(random_bytes(8));
        $call = ToolCall::query()->updateOrCreate(
            ['turn_id' => $this->turn->id, 'tool_call_id' => $callId],
            ['session_id' => $session->id, 'tool' => $this->name(), 'arguments' => $arguments, 'effect' => $effect, 'status' => ToolCallStatus::AwaitingApproval],
        );

        $approval = resolve(RequestApproval::class)->handle(new NewApproval(
            workspace: $session->workspace,
            source: $this->host->approvalSource(),
            title: $preview->title,
            summary: $preview->summary,
            subject: $call,
            run: $this->turn->run_id === null ? null : Run::query()->find($this->turn->run_id),
            dedupeKey: "runtime_tool_call:{$call->id}",
            destination: $preview->destination,
            recipients: $preview->recipients,
            contentPreview: $preview->contentPreview,
            payload: ['tool' => $this->name(), 'arguments' => $arguments, 'effect' => $effect->value],
            form: $preview->form,
            recommendation: ($verdict->safety['level'] ?? null) === 'block' ? ApprovalRecommendation::Reject : ($recommendation === '' ? null : ApprovalRecommendation::Approve),
            recommendationReason: ($verdict->safety['level'] ?? null) === 'block' ? implode(' ', $verdict->safety['reasons'] ?? []) : ($recommendation === '' ? $verdict?->reason : $recommendation),
            safetyVerdict: $verdict?->safety,
            approverIds: $verdict?->approverIds ?: ($session->user_id === null ? [] : [$session->user_id]),
            requestedBy: $session->user,
            expiresAt: $verdict?->expiresAt,
        ));
        $call->forceFill(['approval_id' => $approval->id])->save();

        if ($this->tool instanceof AsksPerson) {
            return 'They have been asked and will answer in the chat. End your reply now without repeating the question; you\'ll get their answer next.';
        }

        return $this->host instanceof DecidesInBackground
            ? "This action needs the person's approval, so it has not run yet: they have been asked. Don't call it again. Carry on with any other parts of the work that don't depend on it, and mention what is waiting for their decision. You'll hear the outcome once they decide."
            : "This action needs the person's approval, so it has not run yet: they have been asked. Don't call it again; tell them what is waiting for their decision. You'll hear the outcome once they decide.";
    }

    /**
     * Record a call that didn't run, so it isn't taken for one that did, and get what the model is told.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function withhold(Request $request, array $arguments, ActionEffect $effect, ToolCallStatus $status, string $told): string
    {
        if ($request->toolCallId() !== null) {
            ToolCall::query()->updateOrCreate(
                ['turn_id' => $this->turn->id, 'tool_call_id' => $request->toolCallId()],
                ['session_id' => $this->turn->session_id, 'tool' => $this->name(), 'arguments' => $arguments, 'effect' => $effect, 'status' => $status, 'result' => $told, 'finished_at' => now()],
            );
        }

        return $told;
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->tool->schema($schema),
            self::RECOMMENDATION => $schema->string()->description('If this action may need the person\'s approval: one short sentence on why you recommend it.'),
        ];
    }
}
