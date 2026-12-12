<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\Auth\ApiKeyAbility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a new API key. */
final class StoreApiKeyRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => [Rule::enum(ApiKeyAbility::class)],
            'expires_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ];
    }

    /**
     * Get the chosen abilities.
     *
     * @return list<ApiKeyAbility>
     */
    public function abilities(): array
    {
        return array_values(array_map(
            fn (mixed $ability): ApiKeyAbility => ApiKeyAbility::from(is_string($ability) ? $ability : ''),
            $this->array('abilities'),
        ));
    }
}
