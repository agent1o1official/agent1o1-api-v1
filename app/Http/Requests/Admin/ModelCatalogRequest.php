<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Ai\ModelSpeed;
use App\Models\Ai\ModelCatalog;
use Illuminate\Validation\Rule;
use Override;

/** Validate a model in the catalogue. */
final class ModelCatalogRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $model = $this->route('model');
        $required = $model instanceof ModelCatalog ? 'sometimes' : 'required';

        return [
            'slug' => [$required, 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9.\-]*$/', Rule::unique('model_catalog', 'slug')->ignore($model instanceof ModelCatalog ? $model->id : null)],
            'display_name' => [$required, 'string', 'max:80'],
            'brand' => [$required, 'string', 'max:40'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'capabilities' => ['sometimes', 'nullable', 'array'],
            'strengths' => ['sometimes', 'nullable', 'array'],
            'strengths.*' => ['string', 'max:60'],
            'speed' => ['sometimes', 'nullable', Rule::enum(ModelSpeed::class)],
            'cost_tier' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5'],
            'is_active' => ['sometimes', 'boolean'],
            'is_internal' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'retires_at' => ['sometimes', 'nullable', 'date'],
            'replacement_slug' => ['sometimes', 'nullable', 'string', Rule::exists('model_catalog', 'slug')],
            'min_plan_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('plans', 'id')],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
