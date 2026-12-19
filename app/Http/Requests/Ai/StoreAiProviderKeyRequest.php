<?php

declare(strict_types=1);

namespace App\Http\Requests\Ai;

use App\Enums\Integrations\ConnectorCredentialScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;

/** Validate a pasted AI provider key. */
final class StoreAiProviderKeyRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|In|string>>
     */
    public function rules(): array
    {
        $providers = config('byok.providers');

        return [
            'execution_provider' => ['required', 'string', Rule::in(array_keys(is_array($providers) ? $providers : []))],
            'api_key' => ['required', 'string', 'min:8', 'max:500'],
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'scope' => ['sometimes', Rule::enum(ConnectorCredentialScope::class)],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
