<?php

declare(strict_types=1);

namespace App\Http\Requests\Ai;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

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
     * Refuse a default that is not one of the allowed models.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = $this->input('allowed_model_catalog_ids');
            $default = $this->input('default_model_catalog_id');

            if (is_array($allowed) && is_string($default) && ! in_array($default, $allowed, true)) {
                $validator->errors()->add('default_model_catalog_id', 'The default model must be one of the allowed models.');
            }
        }];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['allowed_model_catalog_ids.min' => 'Allow at least one model, or allow all of them.'];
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
