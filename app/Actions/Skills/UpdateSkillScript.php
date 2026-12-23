<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\SkillScript;

/** Change a skill's script. */
final readonly class UpdateSkillScript
{
    /**
     * Save the changes.
     *
     * @param  array{name?: string, description?: ?string, language?: string, code?: string, is_enabled?: bool}  $changes
     */
    public function handle(SkillScript $script, array $changes): SkillScript
    {
        $script->update($changes);

        return $script->refresh();
    }
}
