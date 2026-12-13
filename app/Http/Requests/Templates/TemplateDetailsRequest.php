<?php

declare(strict_types=1);

namespace App\Http\Requests\Templates;

use Illuminate\Foundation\Http\FormRequest;

/** Validate how a template or collection is named and shown. */
final class TemplateDetailsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}
     */
    public function details(): array
    {
        /** @var array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string} */
        return $this->validated();
    }
}
