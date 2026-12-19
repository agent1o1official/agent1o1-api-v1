<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a disconnect, with the account to move everything onto first. */
final class DisconnectAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'replace_with' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
