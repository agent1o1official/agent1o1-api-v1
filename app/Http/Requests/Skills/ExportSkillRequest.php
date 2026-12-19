<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a skill to export to a folder of a two-way repository. */
final class ExportSkillRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'skill_id' => ['required', 'uuid'],
            'path' => ['required', 'string', 'max:200'],
        ];
    }
}
