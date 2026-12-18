<?php

declare(strict_types=1);

namespace App\Http\Requests\Approvals;

use App\Models\Approvals\Approval;
use App\Services\Approvals\ApprovalForm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Validator;

/** Validate a decision; approving one with a form needs its answers, rejecting needs none. */
final class DecideApprovalRequest extends FormRequest
{
    /**
     * The answers, checked and typed against the form.
     *
     * @var array<string, mixed>
     */
    private array $checkedInputs = [];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|In|string>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'message' => ['nullable', 'string', 'max:1000'],
            'inputs' => ['nullable', 'array'],
            'arguments' => ['nullable', 'array'],
            'remember' => ['sometimes', 'boolean'],
            'stop' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Check the answers against the approval's form.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $approval = $this->route('approval');

            if (! $approval instanceof Approval || ! $this->approves() || $validator->errors()->isNotEmpty()) {
                return;
            }

            $editable = is_array($approval->payload['arguments'] ?? null) && $approval->form === null ? array_keys($approval->payload['arguments']) : [];

            if (array_diff(array_keys($this->edits()), $editable) !== []) {
                $validator->errors()->add('arguments', 'Only the values the action already has can be changed.');
            }

            $fields = $approval->form['fields'] ?? [];

            if ($fields === []) {
                return;
            }

            $result = ApprovalForm::check($fields, $this->answers());

            foreach ($result['errors'] as $field => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add("inputs.{$field}", $message);
                }
            }

            $this->checkedInputs = $result['values'];
        }];
    }

    /**
     * Get the answers sent, by field key.
     *
     * @return array<string, mixed>
     */
    private function answers(): array
    {
        $inputs = $this->input('inputs');

        return is_array($inputs) ? array_filter($inputs, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /**
     * Get the arguments changed before approving.
     *
     * @return array<string, mixed>
     */
    public function edits(): array
    {
        $arguments = $this->input('arguments');

        return is_array($arguments) ? array_filter($arguments, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /** Determine whether the decision is to approve. */
    public function approves(): bool
    {
        return $this->input('decision') === 'approve';
    }

    /** Determine whether an approved action should run without asking next time. */
    public function remembers(): bool
    {
        return $this->approves() && $this->boolean('remember');
    }

    /** Determine whether a rejection should also stop the work that asked. */
    public function stops(): bool
    {
        return ! $this->approves() && $this->boolean('stop');
    }

    /** Get the note left with the decision. */
    public function note(): ?string
    {
        return $this->filled('message') ? $this->string('message')->toString() : null;
    }

    /**
     * Get the checked answers.
     *
     * @return array<string, mixed>
     */
    public function approvalInputs(): array
    {
        return $this->checkedInputs;
    }
}
