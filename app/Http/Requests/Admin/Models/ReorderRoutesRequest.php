<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models;

class ReorderRoutesRequest extends ModelChangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'route_ids' => ['required', 'array', 'min:1'],
            'route_ids.*' => ['uuid', 'distinct'],
        ];
    }
}
