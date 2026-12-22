<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Integrations\InterfaceFieldType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;

/** Validate a declared run form; keys become top-level input entries, so they carry no dots. */
final class UpdateWorkflowInterfaceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fields' => ['present', 'array', 'max:100'],
            'fields.*.key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_-]*$/'],
            'fields.*.label' => ['nullable', 'string', 'max:255'],
            'fields.*.type' => ['required', Rule::enum(InterfaceFieldType::class)],
            'fields.*.required' => ['nullable', 'boolean'],
            'fields.*.help' => ['nullable', 'string', 'max:1000'],
            'fields.*.default' => ['nullable'],
            'fields.*.options' => ['nullable', 'array'],
            'fields.*.options.*.value' => ['required', 'string', 'max:255'],
            'fields.*.options.*.label' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get the messages for rules that need plainer words.
     *
     * @return array<string, string>
     */
    #[Override]
    public function messages(): array
    {
        return [
            'fields.*.key.regex' => 'An interface field key must start with a letter or underscore and contain only letters, numbers, underscores or hyphens.',
        ];
    }
}
