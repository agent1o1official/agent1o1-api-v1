<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Actions\Skills\CreateSkill;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Integrations\ActionEffect;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Let an agent write itself a new skill, added to its draft. */
final readonly class CreateSkillTool implements ActsWithEffect, Tool
{
    public const string NAME = 'create_skill';

    public function __construct(private Agent $agent, private User $user) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Saves a reusable skill for yourself: a procedure you worked out and will need again. Say in the description when to use it, and write the instructions in Markdown.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $name = Str::limit(trim($request->string('name')->toString()), 255, '');
        $instructions = trim($request->string('instructions')->toString());

        if ($name === '' || $instructions === '' || mb_strlen($instructions) > Skill::INSTRUCTIONS_MAX_LENGTH) {
            return 'A skill needs a name and instructions of up to '.number_format(Skill::INSTRUCTIONS_MAX_LENGTH).' characters.';
        }

        $skill = resolve(CreateSkill::class)->handle($this->agent->workspace, $this->user, ['name' => $name, 'description' => Str::limit($request->string('description')->toString(), Skill::DESCRIPTION_MAX_LENGTH, ''), 'instructions' => $instructions]);
        $this->agent->tools()->create(['kind' => AgentToolKind::Skill, 'ref' => $skill->id]);

        return "Saved as {$skill->slug} and added to your draft. Tell them to publish it to put it live.";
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
        return new ActionPreview(title: 'Create the skill "'.Cast::string($arguments['name'] ?? '').'"', summary: Cast::string($arguments['description'] ?? ''), contentPreview: Cast::string($arguments['instructions'] ?? ''));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['name' => $schema->string()->required(), 'description' => $schema->string()->required(), 'instructions' => $schema->string()->required()];
    }
}
