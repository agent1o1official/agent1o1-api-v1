<?php

declare(strict_types=1);

namespace App\Http\Requests\Triggers;

use Illuminate\Foundation\Http\FormRequest;

/** Validate the filters of the trigger list. */
final class IndexTriggersRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'target_type' => ['nullable', 'string', 'max:64'],
            'target_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
