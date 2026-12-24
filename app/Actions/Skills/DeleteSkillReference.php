<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;

/** Remove a skill's reference, making a new version of the skill. */
final readonly class DeleteSkillReference
{
    /** Remove it. */
    public function handle(Skill $skill, SkillReference $reference): void
    {
        $reference->delete();
        $skill->bumpVersion();
    }
}
