<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;

/** Change a skill's reference; a real change makes a new version of the skill. */
final readonly class UpdateSkillReference
{
    /**
     * Save the changes.
     *
     * @param  array{title?: string, content?: string, sort_order?: int}  $changes
     */
    public function handle(Skill $skill, SkillReference $reference, array $changes): SkillReference
    {
        $reference->update($changes);

        if ($reference->wasChanged(['title', 'content', 'sort_order'])) {
            $skill->bumpVersion();
        }

        return $reference->refresh();
    }
}
