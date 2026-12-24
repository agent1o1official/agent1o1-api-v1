<?php

declare(strict_types=1);

namespace App\Rules\Skills;

use App\Models\Skills\Skill;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/** Refuse a skill name another skill in the workspace has, in any case. */
final readonly class UniqueSkillName implements ValidationRule
{
    public function __construct(
        private ?string $workspaceId,
        private ?Skill $ignore = null,
    ) {}

    /** Run the validation rule. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = Str::lower(is_string($value) ? $value : '');

        $taken = Skill::query()
            ->where('workspace_id', $this->workspaceId)
            ->get(['id', 'name'])
            ->contains(fn (Skill $skill): bool => $skill->id !== $this->ignore?->id && Str::lower($skill->name) === $name);

        if ($taken) {
            $fail('A skill with this name already exists in the workspace.');
        }
    }
}
