<?php

declare(strict_types=1);

namespace App\Http\Requests\Templates;

use App\Enums\Templates\TemplateType;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a Playbook or agent template written from scratch. */
final class CreateTemplateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $workflow = $this->input('type') === TemplateType::Workflow->value;
        $agent = $this->input('type') === TemplateType::Agent->value;

        return [
            'type' => ['required', Rule::in([TemplateType::Workflow->value, TemplateType::Agent->value])],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:60'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
            'content' => ['required', 'array'],
            'content.graph' => [$workflow ? 'required' : 'prohibited', 'array:nodes,edges'],
            'content.graph.nodes' => [$workflow ? 'required' : 'prohibited', 'array', 'max:500'],
            'content.graph.nodes.*.key' => ['required', 'string', 'max:100'],
            'content.graph.nodes.*.type' => ['required', 'string', 'max:150'],
            'content.graph.nodes.*.config' => ['sometimes', 'array'],
            'content.graph.nodes.*.position' => ['sometimes', 'nullable', 'array'],
            'content.graph.edges' => [$workflow ? 'present' : 'prohibited', 'array', 'max:1000'],
            'content.graph.edges.*.from' => ['required', 'string', 'max:100'],
            'content.graph.edges.*.to' => ['required', 'string', 'max:100'],
            'content.graph.edges.*.condition' => ['sometimes', 'nullable', 'string', 'max:100'],
            'content.input_schema' => ['sometimes', 'nullable', 'array'],
            'content.instructions' => [$agent ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:50000'],
            'content.description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'content.autonomy' => [$agent ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:20'],
            'content.settings' => [$agent ? 'sometimes' : 'prohibited', 'nullable', 'array'],
            'content.tools' => [$agent ? 'sometimes' : 'prohibited', 'array', 'max:100'],
            'content.tools.*.kind' => ['required', 'string', 'max:20'],
            'content.tools.*.ref' => ['required', 'string', 'max:150'],
            'content.tools.*.config' => ['sometimes', 'nullable', 'array'],
        ];
    }

    /**
     * Get the details the template is shown with.
     *
     * @return array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}
     */
    public function details(): array
    {
        /** @var array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string} */
        return $this->safe()->only(['description', 'category', 'icon', 'color']);
    }

    /**
     * Get the template's content.
     *
     * @return array<string, mixed>
     */
    public function content(): array
    {
        return Cast::array($this->validated('content'));
    }
}
