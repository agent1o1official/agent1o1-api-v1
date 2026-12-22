<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a skill repository's sync settings. */
final class UpdateSkillSourceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'two_way' => ['required', 'boolean'],
            'branch' => ['nullable', 'string', 'max:255', 'regex:/^[^\s~^:?*\[\\\\]+$/', 'not_regex:/\.\./'],
            'credential_id' => ['nullable', 'string'],
        ];
    }

    /**
     * Get the settings.
     *
     * @return array{two_way: bool, branch: ?string, credential_id: ?string}
     */
    public function settings(): array
    {
        return [
            'two_way' => $this->boolean('two_way'),
            'branch' => $this->filled('branch') ? $this->string('branch')->toString() : null,
            'credential_id' => $this->filled('credential_id') ? $this->string('credential_id')->toString() : null,
        ];
    }
}
