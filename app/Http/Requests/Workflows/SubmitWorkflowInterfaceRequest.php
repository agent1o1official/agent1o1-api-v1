<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Models\Workflows\Workflow;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Foundation\Http\FormRequest;
use Override;

/** Validate a filled-in run form against the form the workflow describes. */
final class SubmitWorkflowInterfaceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workflow = $this->route('workflow');

        return [
            'input' => ['nullable', 'array'],
            'breakpoints' => ['nullable', 'array', 'max:200'],
            'breakpoints.*' => ['string', 'max:255', 'distinct'],
            ...($workflow instanceof Workflow ? resolve(WorkflowInterface::class)->rules($workflow) : []),
        ];
    }

    /**
     * Get the labels people see for the fields.
     *
     * @return array<string, string>
     */
    #[Override]
    public function attributes(): array
    {
        $workflow = $this->route('workflow');

        if (! $workflow instanceof Workflow) {
            return [];
        }

        $labels = [];

        foreach (resolve(WorkflowInterface::class)->describe($workflow)['fields'] as $field) {
            $labels["input.{$field['key']}"] = $field['label'];
        }

        return $labels;
    }
}
