<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use App\Models\Skills\SkillReference;
use App\Models\Skills\SkillScript;
use App\Rules\Skills\SkillFieldRules;
use App\Services\Skills\Packages\SkillPackageWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a new skill, with its references and scripts. */
final class StoreSkillRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = SkillFieldRules::for($this->route('workspace'));

        return [
            ...$rules,
            'name' => ['required', ...$rules['name']],
            'slug' => ['nullable', ...$rules['slug']],
            'instructions' => ['required', ...$rules['instructions']],
            'is_shared' => ['sometimes', ...$rules['is_shared']],
            'references' => ['sometimes', 'array', 'max:50'],
            'references.*.title' => ['required', 'string', 'max:255'],
            'references.*.content' => ['required', 'string', 'max:'.SkillReference::CONTENT_MAX_LENGTH],
            'scripts' => ['sometimes', 'array', 'max:20'],
            'scripts.*.name' => ['required', 'string', 'max:255'],
            'scripts.*.description' => ['nullable', 'string'],
            'scripts.*.language' => ['required', 'string', Rule::in(SkillScript::LANGUAGES)],
            'scripts.*.code' => ['required', 'string', 'max:'.SkillPackageWriter::MAX_FILE_BYTES],
        ];
    }
}
