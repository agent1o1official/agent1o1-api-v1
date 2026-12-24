<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a repository to preview or connect; the repository is checked in full once a pasted link is read. */
final class SkillSourceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'repo' => ['required', 'string', 'max:500'],
            'branch' => ['nullable', 'string', 'max:255'],
            'path' => ['nullable', 'string', 'max:500'],
            'credential_id' => ['nullable', 'string'],
            'is_shared' => ['sometimes', 'boolean'],
            'two_way' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the source's settings.
     *
     * @return array<string, mixed>
     */
    public function source(): array
    {
        /** @var array<string, mixed> */
        return $this->only(['repo', 'branch', 'path', 'credential_id', 'is_shared', 'two_way']);
    }
}
