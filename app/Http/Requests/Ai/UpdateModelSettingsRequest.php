<?php

declare(strict_types=1);

namespace App\Http\Requests\Ai;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Validate which models a workspace offers, and its default. */
final class UpdateModelSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Exists|string>>
     */
    public function rules(): array
    {
        $publicModel = Rule::exists('model_catalog', 'id')->where(fn (Builder $query): Builder => $query->where('is_active', true)->where('is_internal', false));

        return [
            'default_model_catalog_id' => ['sometimes', 'nullable', 'uuid', $publicModel],
            'allowed_model_catalog_ids' => ['sometimes', 'nullable', 'array', 'min:1'],
            'allowed_model_catalog_ids.*' => ['uuid', 'distinct', $publicModel],
        ];
    }

    /**
     * Get the settings to save.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = [];

        foreach (['default_model_catalog_id', 'allowed_model_catalog_ids'] as $key) {
            if ($this->has($key)) {
                $settings[$key] = $this->input($key);
            }
        }

        return $settings;
    }
}
