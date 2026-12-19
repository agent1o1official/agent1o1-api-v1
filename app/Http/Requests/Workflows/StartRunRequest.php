<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate starting a run: its input, and the steps a debug run stops before. */
final class StartRunRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'input' => ['nullable', 'array'],
            'breakpoints' => ['nullable', 'array', 'max:200'],
            'breakpoints.*' => ['string', 'max:255', 'distinct'],
        ];
    }
}
