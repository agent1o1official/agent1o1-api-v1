<?php

declare(strict_types=1);

namespace App\Ai\Agents\Runtime;

use App\Data\Runtime\ModelSettings;
use App\Services\Runtime\Context\PlainDocuments;
use App\Services\Runtime\Loop\TurnClock;
use App\Services\Runtime\Tools\ToolShelf;
use Laravel\Ai\AiManager;
use Laravel\Ai\Attributes\CacheInstructions;
use Laravel\Ai\Attributes\CacheToolDefinitions;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Providers\SupportsWebFetch;
use Laravel\Ai\Contracts\Providers\SupportsWebSearch;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;

/** The agent every runtime turn runs: its host's instructions and the turn's tools, over history the runtime chose to fit the window. */
#[CacheInstructions]
#[CacheToolDefinitions]
#[RepairToolCalls]
final class RuntimeAgent implements Agent, Conversational, HasMiddleware, HasProviderOptions, HasTools
{
    use Promptable;

    /** @var list<ProviderTool|Tool> */
    private array $webTools = [];

    /**
     * @param  list<Tool>  $tools
     * @param  list<Message>  $history
     * @param  ?Tool  $ownSearch  the search to use when a provider has none
     * @param  ?Tool  $ownFetch  the page reader to use when a provider has none
     */
    public function __construct(
        private readonly string $instructions,
        private readonly array $tools,
        private readonly array $history = [],
        private readonly ModelSettings $settings = new ModelSettings,
        private readonly ?ToolShelf $shelf = null,
        private readonly ?TurnClock $clock = null,
        private readonly ?Tool $ownSearch = null,
        private readonly ?Tool $ownFetch = null,
    ) {}

    /**
     * Get the agent ready for the providers a call may run on: their own web tools are used only when every one of them has them, since a provider without them refuses the whole call, and ours otherwise.
     *
     * @param  array<string, string>  $providers  provider name to model id
     * @param  bool  $providerWeb  whether the providers' own web tools may be used at all
     */
    public function on(array $providers, bool $providerWeb = true): self
    {
        $instances = array_map(resolve(AiManager::class)->textProvider(...), array_keys($providers));
        $this->webTools = array_values(array_filter([
            $providerWeb && $this->settings->webSearch && array_all($instances, fn (TextProvider $provider): bool => $provider instanceof SupportsWebSearch) ? new WebSearch : ($this->settings->webSearch ? $this->ownSearch : null),
            $providerWeb && $this->settings->webFetch && array_all($instances, fn (TextProvider $provider): bool => $provider instanceof SupportsWebFetch) ? new WebFetch : ($this->settings->webFetch ? $this->ownFetch : null),
        ]));

        return $this;
    }

    /** Determine whether it was readied with a provider's own web tools. */
    public function usesProviderWeb(): bool
    {
        return array_any($this->webTools, fn (ProviderTool|Tool $tool): bool => $tool instanceof ProviderTool);
    }

    /**
     * Get what wraps each step: the turn's clock, the tools it may see, then its files as the provider reads them.
     *
     * @return list<TurnClock|ToolShelf|class-string<PlainDocuments>>
     */
    public function middleware(): array
    {
        return array_values(array_filter([$this->clock, $this->shelf, PlainDocuments::class]));
    }

    /**
     * Get the effort in the provider's own words, where it has any.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        $effort = $this->settings->effort?->value;

        return match (true) {
            $effort === null => [],
            $provider === Lab::Anthropic => ['output_config' => ['effort' => $effort]],
            in_array($provider, [Lab::OpenAI, Lab::OpenRouter], true) => ['reasoning' => ['effort' => $effort]],
            default => [],
        };
    }

    /** Determine whether the turn stopped for lack of time with work left. */
    public function ranOutOfTime(): bool
    {
        return $this->clock?->ranOut() ?? false;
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

    /** Get the longest a reply may be, in tokens, or null for the model's own limit. */
    public function maxTokens(): ?int
    {
        return $this->settings->maxTokens;
    }

    /** Get the top-p the model runs at, or null for its own. */
    public function topP(): ?float
    {
        return $this->settings->topP;
    }

    /** Get the most steps a turn may take. */
    public function maxSteps(): int
    {
        $limit = config()->integer('runtime.max_steps');

        return min($limit, $this->settings->maxSteps ?? $limit);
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
