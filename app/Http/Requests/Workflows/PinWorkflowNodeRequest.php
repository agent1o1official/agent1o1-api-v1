<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate pinned data for a step: given outright, or taken from a past run of it. */
final class PinWorkflowNodeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'data' => ['required_without:node_run_id', 'prohibits:node_run_id', 'nullable', 'array'],
            'node_run_id' => ['nullable', 'uuid'],
        ];
    }
}
