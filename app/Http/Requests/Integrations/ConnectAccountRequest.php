<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use App\Enums\Integrations\ConnectorCredentialScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate an account connected with typed-in keys or a login. */
final class ConnectAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'connector_id' => ['required', 'uuid', 'exists:connectors,id'],
            'name' => ['required', 'string', 'max:255'],
            'data' => ['present', 'array'],
            'scope' => ['sometimes', Rule::enum(ConnectorCredentialScope::class)],
            'is_default' => ['sometimes', 'boolean'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    /**
     * Get the typed-in fields.
     *
     * @return array<string, mixed>
     */
    public function accountData(): array
    {
        $data = [];

        foreach ($this->array('data') as $key => $value) {
            $data[(string) $key] = $value;
        }

        return $data;
    }
}
