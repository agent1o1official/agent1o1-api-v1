<?php

declare(strict_types=1);

namespace App\Ai\Agents\Runtime;

use App\Data\Runtime\ModelSettings;
use Laravel\Ai\AiManager;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Providers\SupportsWebFetch;
use Laravel\Ai\Contracts\Providers\SupportsWebSearch;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;

/** The agent every runtime turn runs: its host's instructions and the turn's tools, over history the runtime chose to fit the window. */
#[CacheInstructions]
#[CacheToolDefinitions]
#[RepairToolCalls]
final class RuntimeAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    /** @var list<ProviderTool> */
    private array $webTools = [];

    /**
     * @param  list<Tool>  $tools
     * @param  list<Message>  $history
     */
    public function __construct(
        private readonly string $instructions,
        private readonly array $tools,
        private readonly array $history = [],
        private readonly ModelSettings $settings = new ModelSettings,
    ) {}

    /**
     * Get the agent ready for the providers a call may run on: web tools are added only when every one of them has them, since a provider without them refuses the whole call.
     *
     * @param  array<string, string>  $providers  provider name to model id
     */
    public function on(array $providers): self
    {
        $instances = array_map(resolve(AiManager::class)->textProvider(...), array_keys($providers));
        $this->webTools = array_values(array_filter([
            $this->settings->webSearch && array_all($instances, fn (TextProvider $provider): bool => $provider instanceof SupportsWebSearch) ? new WebSearch : null,
            $this->settings->webFetch && array_all($instances, fn (TextProvider $provider): bool => $provider instanceof SupportsWebFetch) ? new WebFetch : null,
        ]));

        return $this;
    }

    /** Get the temperature the model runs at, or null for its own. */
    public function temperature(): ?float
    {
        return $this->settings->temperature;
    }

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return $this->instructions;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return [...$this->tools, ...$this->webTools];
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
