<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate a provider's settings for workspaces. */
final class AiProviderSettingRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            'byok_enabled' => ['sometimes', 'boolean'],
            'connect_enabled' => ['sometimes', 'nullable', 'boolean'],
            'featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'free_tier_note' => ['sometimes', 'nullable', 'string', 'max:200'],
            'disabled_message' => ['sometimes', 'nullable', 'string', 'max:300'],
            'connect_client_id' => ['sometimes', 'nullable', 'string', 'max:500'],
            'connect_client_secret' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get the settings given.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->validated();
    }
}
