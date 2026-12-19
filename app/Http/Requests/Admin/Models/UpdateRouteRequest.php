<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models;

/**
 * Re-orders, switches on or off, or tunes a route. Its provider and model id
 * never change: that would be a different route, so add one instead.
 */
class UpdateRouteRequest extends ModelChangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'priority' => ['sometimes', 'integer', 'between:0,1000'],
            'is_enabled' => ['sometimes', 'boolean'],
            'options' => ['sometimes', 'nullable', 'array'],
            // What members see this route as; empty means the model's maker.
            'member_label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'member_selectable' => ['sometimes', 'boolean'],
        ];
    }
}
