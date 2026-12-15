<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use Illuminate\Foundation\Http\FormRequest;

/** Validate starting a topic. */
final class StoreTopicRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'private' => ['sometimes', 'boolean'],
            'title' => ['required_unless:private,true,1', 'nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
