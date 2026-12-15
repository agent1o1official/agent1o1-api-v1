<?php

declare(strict_types=1);

namespace App\Data\Agents;

use App\Services\Integrations\Nodes\Cast;

/** An agent's optional abilities and model settings, published with its version; only web search and making files are on unless switched off. */
final readonly class AgentSettings
{
    /** @var list<string> */
    public const array SWITCHES = ['web_search', 'web_fetch', 'create_files', 'follow_ups', 'past_chats', 'self_clone', 'edit_instructions', 'edit_skills'];

    public function __construct(
        public bool $webSearch = true,
        public bool $webFetch = false,
        public bool $createFiles = true,
        public bool $followUps = true,
        public bool $pastChats = true,
        public bool $selfClone = false,
        public bool $editInstructions = false,
        public bool $editSkills = false,
        public ?float $temperature = null,
        public ?float $topP = null,
        public ?int $maxTokens = null,
        public ?int $maxSteps = null,
    ) {}

    /**
     * Read them from what an agent or a version keeps.
     *
     * @param  array<array-key, mixed>  $saved
     */
    public static function from(array $saved): self
    {
        $temperature = $saved['temperature'] ?? null;

        return new self(
            webSearch: ($saved['web_search'] ?? true) === true,
            webFetch: ($saved['web_fetch'] ?? false) === true,
            createFiles: ($saved['create_files'] ?? true) === true,
            followUps: ($saved['follow_ups'] ?? true) === true,
            pastChats: ($saved['past_chats'] ?? true) === true,
            selfClone: ($saved['self_clone'] ?? false) === true,
            editInstructions: ($saved['edit_instructions'] ?? false) === true,
            editSkills: ($saved['edit_skills'] ?? false) === true,
            temperature: is_numeric($temperature) ? Cast::float($temperature) : null,
            topP: is_numeric($saved['top_p'] ?? null) ? Cast::float($saved['top_p']) : null,
            maxTokens: is_numeric($saved['max_tokens'] ?? null) ? Cast::int($saved['max_tokens']) : null,
            maxSteps: is_numeric($saved['max_steps'] ?? null) ? Cast::int($saved['max_steps']) : null,
        );
    }

    /**
     * Get them as saved and shown.
     *
     * @return array<string, bool|float|int|null>
     */
    public function toArray(): array
    {
        return [
            'web_search' => $this->webSearch,
            'web_fetch' => $this->webFetch,
            'create_files' => $this->createFiles,
            'follow_ups' => $this->followUps,
            'past_chats' => $this->pastChats,
            'self_clone' => $this->selfClone,
            'edit_instructions' => $this->editInstructions,
            'edit_skills' => $this->editSkills,
            'temperature' => $this->temperature,
            'top_p' => $this->topP,
            'max_tokens' => $this->maxTokens,
            'max_steps' => $this->maxSteps,
        ];
    }
}
