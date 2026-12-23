<?php

declare(strict_types=1);

namespace App\Actions\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;

/** Add a reference to a skill, making a new version of it. */
final readonly class CreateSkillReference
{
    /**
     * Add it, last unless a place is given.
     *
     * @param  array{title: string, content: string, sort_order?: int}  $details
     */
    public function handle(Skill $skill, array $details): SkillReference
    {
        $last = $skill->references()->reorder()->max('sort_order');
        $reference = $skill->references()->create(['sort_order' => is_numeric($last) ? (int) $last + 1 : 0, ...$details]);
        $skill->bumpVersion();

        return $reference;
    }
}
