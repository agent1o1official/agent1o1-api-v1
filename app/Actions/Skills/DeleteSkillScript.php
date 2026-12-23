<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\SkillScript;

/** Remove a skill's script. */
final readonly class DeleteSkillScript
{
    /** Remove it. */
    public function handle(SkillScript $script): void
    {
        $script->delete();
    }
}
