<?php

declare(strict_types=1);

namespace App\Ai\Agents\Runtime;

use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/** The agent every runtime turn runs: its host's instructions and the turn's tools, over history the runtime chose to fit the window. */
#[CacheInstructions]
#[CacheToolDefinitions]
#[RepairToolCalls]
final class RuntimeAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    /**
     * @param  list<Tool>  $tools
     * @param  list<Message>  $history
     */
    public function __construct(
        private readonly string $instructions,
        private readonly array $tools,
        private readonly array $history = [],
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
        return $this->history;
    }
}
