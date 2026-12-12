<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a merge of reviewed original updates, by the two commits that were reviewed. */
final class ApplySkillUpstreamRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'fork_sha' => ['required', 'string', 'max:64'],
            'upstream_sha' => ['required', 'string', 'max:64'],
        ];
    }
}
