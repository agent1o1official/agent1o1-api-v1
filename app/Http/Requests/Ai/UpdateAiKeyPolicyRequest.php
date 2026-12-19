<?php

declare(strict_types=1);

namespace App\Http\Requests\Ai;

use App\Enums\Ai\PlatformKeyUsage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a change to a workspace's AI key policy. */
final class UpdateAiKeyPolicyRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'platform_usage' => ['sometimes', Rule::enum(PlatformKeyUsage::class)],
            'allow_personal_keys' => ['sometimes', 'boolean'],
            'team_keys_cover_personal_assistants' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the settings to save.
     *
     * @return array{platform_usage?: PlatformKeyUsage, allow_personal_keys?: bool, team_keys_cover_personal_assistants?: bool}
     */
    public function settings(): array
    {
        $usage = $this->enum('platform_usage', PlatformKeyUsage::class);

        return array_filter([
            'platform_usage' => $usage,
            'allow_personal_keys' => $this->has('allow_personal_keys') ? $this->boolean('allow_personal_keys') : null,
            'team_keys_cover_personal_assistants' => $this->has('team_keys_cover_personal_assistants') ? $this->boolean('team_keys_cover_personal_assistants') : null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
