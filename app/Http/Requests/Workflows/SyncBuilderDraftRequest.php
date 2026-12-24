<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate the canvas's copy of a builder draft. */
final class SyncBuilderDraftRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'draft_lock_version' => ['required', 'integer', 'min:0'],
            'nodes' => ['present', 'array', 'max:500'],
            'nodes.*.key' => ['required', 'string', 'max:255'],
            'nodes.*.type' => ['required', 'string', 'max:255'],
            'nodes.*.config' => ['nullable', 'array'],
            'nodes.*.position' => ['nullable', 'array'],
            'edges' => ['present', 'array', 'max:2000'],
            'edges.*.from' => ['required', 'string', 'max:255'],
            'edges.*.to' => ['required', 'string', 'max:255'],
            'edges.*.condition' => ['nullable', 'string', 'max:255'],
        ];
    }
}
