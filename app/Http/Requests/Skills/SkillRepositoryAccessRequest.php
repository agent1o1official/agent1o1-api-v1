<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a check of what an account may do with a repository. */
final class SkillRepositoryAccessRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'repo' => ['required', 'string', 'max:200'],
            'branch' => ['nullable', 'string', 'max:255'],
            'credential_id' => ['required', 'string'],
        ];
    }
}
