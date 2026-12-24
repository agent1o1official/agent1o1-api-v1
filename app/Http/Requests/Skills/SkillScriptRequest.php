<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use App\Models\Skills\SkillScript;
use App\Services\Skills\Packages\SkillPackageWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a skill script; a new one needs its name, language and code. */
final class SkillScriptRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'language' => [$presence, 'string', Rule::in(SkillScript::LANGUAGES)],
            'code' => [$presence, 'string', 'max:'.SkillPackageWriter::MAX_FILE_BYTES],
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
