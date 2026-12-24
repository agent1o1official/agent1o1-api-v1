<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate where to publish a skill on GitHub. */
final class PublishSkillRequest extends FormRequest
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
            'branch' => ['required', 'string', 'max:255'],
            'credential_id' => ['required', 'string'],
            'path' => ['required', 'string', 'max:200'],
            'keep_synced' => ['required', 'boolean'],
        ];
    }

    /**
     * Get the destination.
     *
     * @return array{repo: string, branch: string, credential_id: string, path: string, keep_synced: bool}
     */
    public function destination(): array
    {
        return [
            'repo' => $this->string('repo')->toString(),
            'branch' => $this->string('branch')->toString(),
            'credential_id' => $this->string('credential_id')->toString(),
            'path' => trim($this->string('path')->toString(), '/'),
            'keep_synced' => $this->boolean('keep_synced'),
        ];
    }
}
