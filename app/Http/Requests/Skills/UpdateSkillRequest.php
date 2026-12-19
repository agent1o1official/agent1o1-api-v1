<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use App\Models\Skills\Skill;
use App\Rules\Skills\SkillFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/** Validate changes to a skill's own fields. */
final class UpdateSkillRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $skill = $this->route('skill');

        return array_map(fn (array $rules): array => ['sometimes', ...$rules], SkillFieldRules::for($this->route('workspace'), $skill instanceof Skill ? $skill : null));
    }
}
