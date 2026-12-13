<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Validate carrying on a debug run: to the next breakpoint, or one step. */
final class ContinueRunRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|In|string>>
     */
    public function rules(): array
    {
        return ['mode' => ['required', Rule::in(['continue', 'step'])]];
    }
}
