<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Enums\Integrations\InterfaceFieldType;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Templates\TemplatePaths;
use Illuminate\Validation\Rule;

/**
 * Describe a workflow's run form: the fields a caller supplies as the run's input.
 *
 * In order: the graph's Input steps; else the fields declared on the
 * workflow; else every {{ input.* }} the graph reads, so an unannotated
 * workflow still offers a usable form. The published graph is read when
 * there is one, since that is what a run executes.
 *
 * @phpstan-import-type FormField from WorkflowIo
 */
final readonly class WorkflowInterface
{
    /**
     * Describe the form and where its fields came from.
     *
     * @return array{source: string, fields: list<FormField>}
     */
    public function describe(Workflow $workflow): array
    {
        $fromNodes = WorkflowIo::fields($this->graph($workflow));

        if ($fromNodes !== []) {
            return ['source' => 'nodes', 'fields' => $fromNodes];
        }

        $declared = Cast::rows($workflow->input_schema['fields'] ?? []);

        if ($declared !== []) {
            return ['source' => 'declared', 'fields' => array_map($this->normalize(...), $declared)];
        }

        return ['source' => 'derived', 'fields' => $this->derive($this->graph($workflow))];
    }

    /**
     * Get the names a finished run returns values under.
     *
     * @return list<array{name: string}>
     */
    public function outputs(Workflow $workflow): array
    {
        return array_map(fn (string $name): array => ['name' => $name], WorkflowIo::outputNames($this->graph($workflow)));
    }

    /**
     * Get the rules for a submitted form, under input.* like the run payload.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(Workflow $workflow): array
    {
        $rules = [];

        foreach ($this->describe($workflow)['fields'] as $field) {
            $type = InterfaceFieldType::tryFrom($field['type']) ?? InterfaceFieldType::String;
            $rule = [$field['required'] ? 'required' : 'nullable', ...$type->rules()];

            if ($type === InterfaceFieldType::Select && $field['options'] !== []) {
                $rule[] = Rule::in(array_column($field['options'], 'value'));
            }

            $rules["input.{$field['key']}"] = $rule;
        }

        return $rules;
    }

    /**
     * Fill in the defaults a submission left out.
     *
     * @param  array<string, mixed>  $submitted
     *
     * @return array<string, mixed>
     */
    public function applyDefaults(Workflow $workflow, array $submitted): array
    {
        foreach ($this->describe($workflow)['fields'] as $field) {
            if (! array_key_exists($field['key'], $submitted) && $field['default'] !== null) {
                $submitted[$field['key']] = $field['default'];
            }
        }

        return $submitted;
    }

    /**
     * Get a field for each top-level input the graph reads; a deeper read means a JSON field.
     *
     * @param  array{nodes: list<array{config: array<string, mixed>}>}  $graph
     *
     * @return list<FormField>
     */
    private function derive(array $graph): array
    {
        $fields = [];

        foreach ($graph['nodes'] as $node) {
            foreach (TemplatePaths::referencedIn($node['config']) as $path) {
                if (! str_starts_with($path, 'input.')) {
                    continue;
                }

                $rest = substr($path, strlen('input.'));
                $key = explode('.', $rest)[0];

                if ($key === '') {
                    continue;
                }

                $json = str_contains($rest, '.') || ($fields[$key]['type'] ?? null) === InterfaceFieldType::Json->value;
                $fields[$key] = $this->normalize(['key' => $key, 'label' => $key, 'type' => $json ? InterfaceFieldType::Json->value : InterfaceFieldType::String->value]);
            }
        }

        ksort($fields);

        return array_values($fields);
    }

    /**
     * Get the graph a run would execute, with positions so Input steps keep their canvas order.
     *
     * @return array{nodes: list<array{key: string, type: string, config: array<string, mixed>, position?: ?array<string, mixed>}>, edges: list<array{from: string, to: string, condition: ?string}>}
     */
    private function graph(Workflow $workflow): array
    {
        return $workflow->currentVersion?->editorGraph() ?? $workflow->editorGraph();
    }

    /**
     * Fill in every part of a field.
     *
     * @param  array<string, mixed>  $field
     *
     * @return FormField
     */
    private function normalize(array $field): array
    {
        $key = Cast::string($field['key'] ?? '');
        $help = Cast::string($field['help'] ?? '');

        return [
            'key' => $key,
            'label' => Cast::string($field['label'] ?? '') ?: $key,
            'type' => (InterfaceFieldType::tryFrom(Cast::string($field['type'] ?? '')) ?? InterfaceFieldType::String)->value,
            'required' => (bool) ($field['required'] ?? false),
            'help' => $help !== '' ? $help : null,
            'default' => $field['default'] ?? null,
            'options' => array_map(fn (array $option): array => ['value' => Cast::string($option['value'] ?? ''), 'label' => Cast::string($option['label'] ?? $option['value'] ?? '')], Cast::rows($field['options'] ?? [])),
        ];
    }
}
