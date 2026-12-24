<?php

declare(strict_types=1);

namespace App\Rules\Skills;

use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** The rules a skill's own fields follow; names and slugs are unique in the workspace. */
final class SkillFieldRules
{
    /**
     * Get the rules, leaving out the skill being changed.
     *
     * @return array<string, list<string|Unique|UniqueSkillName>>
     */
    public static function for(mixed $workspace, ?Skill $ignore = null): array
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : null;

        return [
            'name' => ['string', 'max:255', new UniqueSkillName($workspaceId, $ignore)],
            'slug' => ['string', 'max:255', 'alpha_dash', Rule::unique('skills', 'slug')->where('workspace_id', $workspaceId)->ignore($ignore?->id)],
            'description' => ['nullable', 'string', 'max:'.Skill::DESCRIPTION_MAX_LENGTH],
            'category' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tags' => ['nullable', 'array', 'max:50'],
            'tags.*' => ['string', 'max:64'],
            'instructions' => ['string', 'max:'.Skill::INSTRUCTIONS_MAX_LENGTH],
            'is_shared' => ['boolean'],
        ];
    }
}
