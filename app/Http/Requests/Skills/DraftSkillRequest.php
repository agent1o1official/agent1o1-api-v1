<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Validate a request to draft a skill from a description, on a public model. */
final class DraftSkillRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Exists|string>>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'model_catalog_id' => ['bail', 'required', 'uuid', Rule::exists('model_catalog', 'id')->where(fn (Builder $query): Builder => $query->where('is_active', true)->where('is_internal', false))],
        ];
    }
}
