<?php

declare(strict_types=1);

namespace App\Services\Agents\Safety;

use App\Ai\Agents\Agents\ActionReviewerAgent;
use App\Data\Agents\AgentDefinition;
use App\Data\Ai\AiCallRequest;
use App\Enums\Runtime\MessageRole;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/** Ask the reviewer model about one action; a review that fails means the person decides. */
final readonly class ActionReviewer
{
    private const int EARLIER_ACTIONS = 10;

    public function __construct(private AiCalls $calls) {}

    /**
     * Review it, getting whether it is safe to run and why.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array{safe: bool, reason: string}
     */
    public function review(AgentDefinition $agent, Session $session, string $model, string $tool, array $arguments): array
    {
        $request = Cast::string($session->messages()->where('role', MessageRole::User)->latest()->latest('id')->value('content'));
        $earlier = ToolCall::query()->where('session_id', $session->id)->whereNotNull('finished_at')->latest()->latest('id')->limit(self::EARLIER_ACTIONS)->get()->reverse()
            ->map(fn (ToolCall $call): string => "- {$call->tool} ({$call->status->value}): ".Str::limit((string) json_encode($call->arguments), 300))->implode("\n");

        try {
            $verdict = $this->calls->run(
                new AiCallRequest($session->workspace, 'agent_action_review', userId: $session->user_id, model: $model, reason: 'Agent action review'),
                fn (array $providers): StructuredAgentResponse => new ActionReviewerAgent()->prompt(ActionReviewerAgent::promptFor($agent->instructions, $request, $tool, $arguments, $earlier), provider: $providers),
            )->result->toArray();
        } catch (Throwable $exception) {
            report($exception);

            return ['safe' => false, 'reason' => "The safety review couldn't be done, so you decide."];
        }

        return ['safe' => ($verdict['risk'] ?? null) === 'low', 'reason' => Str::limit(trim(Cast::string($verdict['reason'] ?? '')), 500) ?: 'The reviewer gave no reason.'];
    }
}
