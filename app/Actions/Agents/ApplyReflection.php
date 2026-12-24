<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Actions\Skills\CreateSkill;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Agents\ReflectionStatus;
use App\Enums\Agents\ReflectionType;
use App\Exceptions\Agents\ReflectionNotApplicable;
use App\Models\Agents\AgentReflection;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use Illuminate\Support\Facades\DB;

/**
 * Apply a reflection a member approved, or one the agent's settings let apply on its own, to the agent's draft: a new skill is made and given to the agent, a skill gets its new instructions, the draft gets the new instructions. Publishing still puts it live.
 *
 * A missing tool can't be granted for them: applying one only marks it handled.
 */
final readonly class ApplyReflection
{
    public function __construct(private CreateSkill $createSkill) {}

    /**
     * Apply it; without a member, it was applied on its own and any new skill is made in the agent creator's name, else the workspace owner's.
     *
     * @throws ReflectionNotApplicable
     */
    public function handle(AgentReflection $reflection, ?User $user = null): AgentReflection
    {
        if ($reflection->status !== ReflectionStatus::Pending) {
            throw new ReflectionNotApplicable("This reflection is already {$reflection->status->value}.");
        }

        return DB::transaction(function () use ($reflection, $user): AgentReflection {
            $agent = $reflection->agent;
            $maker = $user ?? $agent->creator ?? $agent->workspace->owner ?? throw new ReflectionNotApplicable('There is no one to make the skill for.');

            match ($reflection->type) {
                ReflectionType::NewSkill => $agent->tools()->create(['kind' => AgentToolKind::Skill, 'ref' => $this->createSkill->handle($agent->workspace, $maker, ['name' => $reflection->title, 'description' => $reflection->rationale, 'instructions' => $reflection->proposed_text])->id]),
                ReflectionType::SkillFix => $this->fixSkill($reflection),
                ReflectionType::InstructionUpdate => $agent->update(['instructions' => $reflection->proposed_text]),
                ReflectionType::ToolAccess => null,
            };

            $reflection->update(['status' => ReflectionStatus::Applied, 'decided_by' => $user?->id, 'decided_at' => now()]);

            return $reflection;
        });
    }

    /**
     * Give the skill its new instructions, unless it is kept in a repository.
     *
     * @throws ReflectionNotApplicable
     */
    private function fixSkill(AgentReflection $reflection): void
    {
        $skill = $reflection->targetSkill;

        if (! $skill instanceof Skill) {
            throw new ReflectionNotApplicable('The skill it would fix is gone.');
        }

        if ($skill->skill_source_id !== null) {
            throw new ReflectionNotApplicable('This skill is synced from a repository. Make the change there.');
        }

        $skill->update(['instructions' => $reflection->proposed_text]);
        $skill->bumpVersion();
    }
}
