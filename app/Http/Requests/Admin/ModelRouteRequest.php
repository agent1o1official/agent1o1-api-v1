<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Ai\ModelRoute;
use Override;

/** Validate a provider route that runs a catalogue model. */
final class ModelRouteRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $required = $this->route('route') instanceof ModelRoute ? 'sometimes' : 'required';

        return [
            'execution_provider' => [$required, 'string', 'max:40'],
            'execution_model_id' => [$required, 'string', 'max:160'],
            'member_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'member_selectable' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'is_enabled' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'nullable', 'array'],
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
