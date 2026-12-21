<?php

declare(strict_types=1);

namespace App\Http\Requests\Knowledge;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate which knowledge base document to read or remove. */
final class KnowledgeDocumentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', 'max:255'],
            'collection' => ['nullable', 'string', 'max:255'],
            'private' => ['sometimes', 'boolean'],
            'external_id' => ['nullable', 'string', 'max:255'],
        ];
    }
}
