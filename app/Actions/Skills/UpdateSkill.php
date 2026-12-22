<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Exceptions\Skills\SkillIsSynced;
use App\Models\Skills\Skill;

/**
 * Change a skill's fields; new instructions bump its version.
 *
 * A synced skill takes only changes to how it is shown and shared here.
 */
final readonly class UpdateSkill
{
    private const array SYNCED_EDITABLE = ['category', 'icon', 'color', 'tags', 'is_shared'];

    /**
     * Save the changes.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SkillIsSynced
     */
    public function handle(Skill $skill, array $data): Skill
    {
        if (array_diff(array_keys($data), self::SYNCED_EDITABLE) !== []) {
            $skill->ensureEditable();
        }

        $skill->fill($data);

        // A rename here is meant for the repository too.
        if ($skill->isDirty('name')) {
            $skill->source_name = null;
        }

        if ($skill->isDirty('instructions')) {
            $skill->version++;
        }

        $skill->save();

        return $skill;
    }
}
