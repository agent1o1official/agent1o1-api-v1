<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate a test of one step: stand-ins for the run input and earlier outputs, and unsaved settings. */
final class TestWorkflowNodeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'input' => ['nullable', 'array'],
            'nodes' => ['nullable', 'array'],
            'config' => ['nullable', 'array'],
        ];
    }
}
