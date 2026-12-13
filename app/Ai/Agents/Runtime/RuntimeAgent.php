<?php

declare(strict_types=1);

namespace App\Ai\Agents\Runtime;

use App\Enums\Runtime\MessageRole;
use App\Models\Runtime\Message as SessionMessage;
use App\Models\Runtime\Session;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/**
 * The agent every runtime turn runs: its host's instructions and tools over the session's recent history.
 *
 * History leaves out the message being answered and empty replies.
 */
#[CacheInstructions]
#[CacheToolDefinitions]
#[RepairToolCalls]
final class RuntimeAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    /**
     * @param  list<Tool>  $tools
     */
    public function __construct(
        private readonly Session $session,
        private readonly string $instructions,
        private readonly array $tools,
        private readonly ?string $excludeMessageId = null,
    ) {}

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return $this->instructions;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return $this->tools;
    }

    /** Get the most steps a turn may take. */
    public function maxSteps(): int
    {
        return config()->integer('runtime.max_steps');
    }

    /** Get the longest a turn may run, in seconds. */
    public function timeout(): int
    {
        return config()->integer('runtime.turn_timeout');
    }

    /**
     * Get the list of messages comprising the conversation so far.
     *
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return array_values($this->session->messages()
            ->whereNot('content', '')
            ->when($this->excludeMessageId !== null, fn (Builder $query): Builder => $query->whereKeyNot($this->excludeMessageId))
            ->latest()
            ->latest('id')
            ->limit(config()->integer('runtime.history_messages'))
            ->get()
            ->reverse()
            ->skipUntil(fn (SessionMessage $message): bool => $message->role === MessageRole::User)
            ->map(fn (SessionMessage $message): Message => new Message($message->role->value, $message->content))
            ->all());
    }
}
