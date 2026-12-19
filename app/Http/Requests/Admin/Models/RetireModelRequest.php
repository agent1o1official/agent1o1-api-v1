<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models;

class RetireModelRequest extends ModelChangeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'replacement_slug' => ['nullable', 'string', 'max:80'],
        ];
    }
}
