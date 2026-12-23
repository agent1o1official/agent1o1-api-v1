<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillScript;

/** Add a script to a skill. */
final readonly class CreateSkillScript
{
    /**
     * Add it.
     *
     * @param  array{name: string, description?: ?string, language: string, code: string, is_enabled?: bool}  $details
     */
    public function handle(Skill $skill, array $details): SkillScript
    {
        return $skill->scripts()->create($details);
    }
}
