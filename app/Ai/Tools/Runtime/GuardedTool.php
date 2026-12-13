<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Approvals\RequestApproval;
use App\Contracts\Runtime\ActsWithEffect;
use App\Contracts\Runtime\SessionHost;
use App\Data\Approvals\NewApproval;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\ToolCallStatus;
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
 * The call runs later, exactly once, when it is approved.
 */
final readonly class GuardedTool implements Tool
{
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

    /** Run the call, or hold it for approval. */
    public function handle(Request $request): Stringable|string
    {
        $arguments = $request->all();
        $effect = $this->tool->effect($arguments);

        if ($effect->rank() < $this->threshold->rank()) {
            return $this->tool->handle($request);
        }

        $session = $this->turn->session;
        $callId = $request->toolCallId() ?? bin2hex(random_bytes(8));
        $call = ToolCall::query()->updateOrCreate(
            ['turn_id' => $this->turn->id, 'tool_call_id' => $callId],
            ['session_id' => $session->id, 'tool' => $this->name(), 'arguments' => $arguments, 'effect' => $effect, 'status' => ToolCallStatus::AwaitingApproval],
        );
        $preview = $this->tool->preview($arguments);

        $approval = resolve(RequestApproval::class)->handle(new NewApproval(
            workspace: $session->workspace,
            source: $this->host->approvalSource(),
            title: $preview->title,
            summary: $preview->summary,
            subject: $call,
            dedupeKey: "runtime_tool_call:{$call->id}",
            destination: $preview->destination,
            recipients: $preview->recipients,
            contentPreview: $preview->contentPreview,
            payload: ['tool' => $this->name(), 'arguments' => $arguments, 'effect' => $effect->value],
            approverIds: $session->user_id === null ? [] : [$session->user_id],
            requestedBy: $session->user,
        ));
        $call->forceFill(['approval_id' => $approval->id])->save();

        return "This action needs the person's approval, so it has not run yet: they have been asked. Don't call it again; tell them what is waiting for their decision. You'll hear the outcome once they decide.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }
}
