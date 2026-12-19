<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Actions\Skills\UpdateSkill;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Exceptions\Skills\SkillIsSynced;
use App\Models\Agents\Agent;
use App\Models\Skills\Skill;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Let an agent improve one of the skills it was given. */
final readonly class UpdateSkillTool implements ActsWithEffect, Tool
{
    public const string NAME = 'update_skill';

    /**
     * @param  list<string>  $skillIds
     */
    public function __construct(private Agent $agent, private array $skillIds) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Replaces the instructions of one of your skills with a better version, by its slug. Load it with use_skill first and keep every step that still applies.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $skill = Skill::query()->where('workspace_id', $this->agent->workspace_id)->whereKey($this->skillIds)->where('slug', $request->string('slug')->toString())->first();
        $instructions = trim($request->string('instructions')->toString());

        if (! $skill instanceof Skill || $instructions === '' || mb_strlen($instructions) > Skill::INSTRUCTIONS_MAX_LENGTH) {
            return $skill instanceof Skill ? 'Give the complete new instructions.' : 'You have no skill with that slug.';
        }

        try {
            resolve(UpdateSkill::class)->handle($skill, ['instructions' => $instructions]);
        } catch (SkillIsSynced) {
            return 'This skill is synced from a repository, so it can only be changed there.';
        }

        return "Updated {$skill->slug}.";
    }

    /**
     * It changes something that lasts.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Show what would change.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview(title: 'Change the skill '.Cast::string($arguments['slug'] ?? ''), summary: Cast::string($arguments['reason'] ?? ''), contentPreview: Cast::string($arguments['instructions'] ?? ''));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['slug' => $schema->string()->required(), 'instructions' => $schema->string()->required(), 'reason' => $schema->string()->required()];
    }
}
