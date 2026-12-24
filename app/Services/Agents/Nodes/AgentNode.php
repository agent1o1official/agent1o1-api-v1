<?php

declare(strict_types=1);

namespace App\Services\Agents\Nodes;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\DeclaresOutputSchema;
use App\Contracts\Integrations\Node;
use App\Contracts\Integrations\SendsToModel;
use App\Data\Integrations\NodeContext;
use App\Enums\Agents\ConversationSource;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\TurnStatus;
use App\Exceptions\Integrations\StepAwaitsCallback;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Runtime\Message;
use App\Models\Runtime\Turn;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

/**
 * Ask one of the workspace's agents, with its instructions, skills and tools, and carry on with its reply.
 *
 * The agent answers in its own published version and its own conversation,
 * charged as an agent turn, so the step adds no usage of its own. The step
 * waits while the agent works; an earlier step's conversation can be carried
 * on to keep its context.
 */
#[AsNode(type: 'agent', category: 'ai-automation', icon: 'robot-01')]
final readonly class AgentNode implements DeclaresEffect, DeclaresOutputSchema, Node, SendsToModel
{
    /** How long the step waits for the agent before it fails. */
    public const int TIMEOUT_SECONDS = 1800;

    public function __construct(private StartAgentConversation $start, private SendAgentMessage $send) {}

    /** Get the node's name. */
    public function name(): string
    {
        return 'Agent';
    }

    /** Get what the node does. */
    public function description(): string
    {
        return 'Asks one of your agents, with its instructions, skills and tools, and returns its reply.';
    }

    /**
     * Get what the step changes: nothing itself; the agent's own actions wait for approval as it is set to.
     *
     * @param  array<string, mixed>  $config
     */
    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    /**
     * Get the config schema.
     *
     * @return array<string, mixed>
     */
    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['agent_id'],
            'properties' => [
                'agent_id' => Field::dynamic('Agent', 'workspace.agents', allowCustom: false),
                'prompt' => Field::textarea('Message', 'What to ask the agent. Defaults to the run input\'s message.'),
                'previous_conversation_id' => Field::advanced(Field::text('Continue conversation', 'A conversation ID from an earlier Agent step, to keep its context.')),
            ],
        ];
    }

    /**
     * Get the output schema.
     *
     * @return array<string, mixed>
     */
    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'text' => ['title' => 'Reply', 'description' => 'What the agent answered.'],
                'conversation_id' => ['title' => 'Conversation ID', 'description' => 'Pass it to a later Agent step to carry the conversation on.'],
            ],
        ];
    }

    /**
     * Ask the agent, waiting for its reply unless it is already in.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     *
     * @throws StepAwaitsCallback while the agent works
     */
    public function execute(NodeContext $context, array $config): array
    {
        // Only a run can wait for the reply; as a tool it would leave the agent working unseen, and able to call itself without end.
        if ($context->runId === null) {
            throw new RuntimeException('The Agent step only works inside a Playbook.');
        }

        $agent = Agent::query()->where('workspace_id', $context->workspaceId)->find(Cast::string($config['agent_id'] ?? '')) ?? throw new RuntimeException('That agent does not exist in this workspace.');
        $prompt = trim(Cast::string($config['prompt'] ?? data_get($context->input, 'input.message', '')));

        if ($prompt === '') {
            throw new RuntimeException('Give the agent a message to answer.');
        }

        $conversation = $this->conversation($agent, $context, Cast::string($config['previous_conversation_id'] ?? ''));
        $turn = $this->send->handle($conversation, $prompt)->refresh();

        if (in_array($turn->status, [TurnStatus::Completed, TurnStatus::Failed, TurnStatus::Cancelled], true)) {
            return self::outputFor($turn, $conversation);
        }

        throw new StepAwaitsCallback(['awaiting_turn_id' => $turn->id, 'conversation_id' => $conversation->id], self::TIMEOUT_SECONDS);
    }

    /**
     * Get the step's output once the agent's turn is over.
     *
     * @return array{text: string, conversation_id: string}
     *
     * @throws RuntimeException when the turn failed or was stopped
     */
    public static function outputFor(Turn $turn, AgentConversation $conversation): array
    {
        if ($turn->status !== TurnStatus::Completed) {
            throw new RuntimeException('The agent could not answer: '.Cast::string($turn->getAttribute('error') ?? 'it stopped before replying.'));
        }

        return ['text' => Cast::string(Message::query()->whereKey($turn->reply_message_id)->value('content')), 'conversation_id' => $conversation->id];
    }

    /** Carry on an earlier step's conversation with the same agent, or start one. */
    private function conversation(Agent $agent, NodeContext $context, string $previous): AgentConversation
    {
        $earlier = $previous === '' ? null : AgentConversation::query()->where('agent_id', $agent->id)->where('source', ConversationSource::Workflow)->find($previous);

        return $earlier instanceof AgentConversation ? $earlier : $this->start->handle($agent, $context->userId === null ? null : User::query()->find($context->userId), ConversationSource::Workflow, title: 'Workflow step');
    }
}
