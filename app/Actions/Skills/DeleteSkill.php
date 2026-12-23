<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Exceptions\Skills\SkillIsSynced;
use App\Models\Skills\Skill;

/** Delete a skill; a synced one goes from its repository instead. */
final readonly class DeleteSkill
{
    /**
     * Delete it.
     *
     * @throws SkillIsSynced
     */
    public function handle(Skill $skill): void
    {
        $skill->ensureEditable();
        $skill->delete();
    }
}
