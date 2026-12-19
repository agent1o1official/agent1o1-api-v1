<?php

declare(strict_types=1);

namespace App\Data\Agents;

use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\AgentToolKind;

/** What an agent is when it runs: a published version's snapshot, or its draft for a test. */
final readonly class AgentDefinition
{
    /**
     * @param  list<array{kind: string, ref: string, config: ?array<string, mixed>, exposed_fields: ?list<string>, rule: ?array<string, mixed>}>  $tools
     * @param  ?array<string, mixed>  $modelSource
     */
    public function __construct(
        public string $agentId,
        public string $name,
        public ?string $description,
        public ?string $instructions,
        public ?string $modelCatalogId,
        public AgentAutonomy $autonomy,
        public array $tools,
        public ?int $version = null,
        public AgentSettings $settings = new AgentSettings,
        public ?array $modelSource = null,
    ) {}

    /** Get it acting more or less freely, for one conversation. */
    public function acting(AgentAutonomy $autonomy): self
    {
        return new self($this->agentId, $this->name, $this->description, $this->instructions, $this->modelCatalogId, $autonomy, $this->tools, $this->version, $this->settings, $this->modelSource);
    }

    /**
     * Get the tools of one kind.
     *
     * @return list<array{kind: string, ref: string, config: ?array<string, mixed>, exposed_fields: ?list<string>, rule: ?array<string, mixed>}>
     */
    public function toolsOf(AgentToolKind $kind): array
    {
        return array_values(array_filter($this->tools, fn (array $tool): bool => $tool['kind'] === $kind->value));
    }

    /**
     * Get the refs of the tools of one kind.
     *
     * @return list<string>
     */
    public function refsOf(AgentToolKind $kind): array
    {
        return array_column($this->toolsOf($kind), 'ref');
    }
}
