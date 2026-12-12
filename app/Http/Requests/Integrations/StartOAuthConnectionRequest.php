<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use App\Enums\Integrations\ConnectorCredentialScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Validate starting an OAuth connection.
 *
 * The redirect URI must be on our own frontend, so an app's code can't be sent anywhere else.
 */
final class StartOAuthConnectionRequest extends FormRequest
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
            'redirect_uri' => ['required', 'url', 'starts_with:'.rtrim(config()->string('app.frontend_url'), '/').'/'],
            'scope' => ['sometimes', Rule::enum(ConnectorCredentialScope::class)],
            'connector_credential_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
