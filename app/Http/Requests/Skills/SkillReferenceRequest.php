<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use App\Models\Skills\SkillReference;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a skill reference; a new one needs its title and content. */
final class SkillReferenceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'string', 'max:255'],
            'content' => [$presence, 'string', 'max:'.SkillReference::CONTENT_MAX_LENGTH],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
