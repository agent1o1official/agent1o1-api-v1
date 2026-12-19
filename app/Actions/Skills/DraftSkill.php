<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Ai\Agents\Skills\SkillDraftAgent;
use App\Data\Ai\AiCallRequest;
use App\Exceptions\Ai\ModelUnavailable;
use App\Exceptions\Billing\CostLimitReached;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillScript;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Draft a skill from a member's description, for them to review before saving; charged as a skill draft.
 *
 * Anything the model returns outside the allowed categories, icons, colors and languages is replaced or dropped.
 */
final readonly class DraftSkill
{
    public function __construct(
        private AiCalls $calls,
        private WorkspaceModels $models,
        private CreditGate $creditGate,
    ) {}

    /**
     * Draft the skill.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     * @throws ModelUnavailable
     * @throws CostLimitReached
     * @throws InsufficientCredits
     */
    public function handle(Workspace $workspace, User $user, ModelCatalog $model, string $prompt): array
    {
        if (! $this->models->allows($workspace->id, $model->id)) {
            throw ValidationException::withMessages(['model_catalog_id' => "This model isn't allowed in this workspace."]);
        }

        $this->creditGate->assertCanSpend($workspace);

        $outcome = $this->calls->run(
            new AiCallRequest($workspace, 'skill_draft', userId: $user->id, model: $model->slug, reason: 'Skill draft'),
            fn (array $providers): StructuredAgentResponse => (new SkillDraftAgent)->prompt($prompt, provider: $providers),
        );

        return $this->normalize($outcome->result->toArray());
    }

    /**
     * Keep only the parts of the draft a skill can have.
     *
     * @param  array<mixed>  $draft
     *
     * @return array<string, mixed>
     */
    private function normalize(array $draft): array
    {
        $text = fn (mixed $value): string => is_string($value) ? trim($value) : '';

        $references = array_values(array_filter(
            array_map(fn (array $reference): array => ['title' => Str::limit($text($reference['title'] ?? null), 255, ''), 'content' => $text($reference['content'] ?? null)], Cast::rows($draft['references'] ?? [])),
            fn (array $reference): bool => $reference['title'] !== '' && $reference['content'] !== '',
        ));

        $scripts = array_values(array_filter(
            array_map(fn (array $script): array => [
                'name' => Str::limit($text($script['name'] ?? null), 255, ''),
                'description' => $text($script['description'] ?? null),
                'language' => $text($script['language'] ?? null),
                'code' => $text($script['code'] ?? null),
            ], Cast::rows($draft['scripts'] ?? [])),
            fn (array $script): bool => $script['name'] !== '' && $script['code'] !== '' && in_array($script['language'], SkillScript::LANGUAGES, true),
        ));

        return [
            'name' => Str::limit($text($draft['name'] ?? null), 255, ''),
            'description' => $text($draft['description'] ?? null),
            'category' => $this->pick($draft['category'] ?? null, Skill::CATEGORIES),
            'icon' => $this->pick($draft['icon'] ?? null, Skill::ICONS),
            'color' => $this->pick($draft['color'] ?? null, Skill::COLORS),
            'tags' => array_slice(array_values(array_unique(array_filter(array_map($text, Cast::array($draft['tags'] ?? []))))), 0, 5),
            'instructions' => $text($draft['instructions'] ?? null),
            'references' => $references,
            'scripts' => $scripts,
        ];
    }

    /**
     * Keep a value that is one of the allowed ones, else the first of them.
     *
     * @param  non-empty-list<string>  $allowed
     */
    private function pick(mixed $value, array $allowed): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $allowed[0];
    }
}
