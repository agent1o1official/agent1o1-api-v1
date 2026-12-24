<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a renamed account, its replaced keys, or when it runs out. */
final class UpdateConnectedAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'data' => ['sometimes', 'array'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
