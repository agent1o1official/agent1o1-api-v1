<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate a whole draft graph from the canvas. */
final class ReplaceGraphRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'nodes' => ['present', 'array', 'max:500'],
            'nodes.*.key' => ['required', 'string', 'max:255'],
            'nodes.*.type' => ['required', 'string', 'max:255'],
            'nodes.*.config' => ['nullable', 'array'],
            'nodes.*.position' => ['nullable', 'array'],
            'edges' => ['present', 'array', 'max:2000'],
            'edges.*.from' => ['required', 'string', 'max:255'],
            'edges.*.to' => ['required', 'string', 'max:255'],
            'edges.*.condition' => ['nullable', 'string', 'max:255'],
            'base_version' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Get the graph, typed.
     *
     * @return array{nodes: list<array{key: string, type: string, config?: ?array<string, mixed>, position?: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition?: ?string}>}
     */
    public function graph(): array
    {
        /** @var array{nodes: list<array{key: string, type: string, config?: ?array<string, mixed>, position?: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition?: ?string}>} */
        return $this->safe()->only(['nodes', 'edges']);
    }
}
