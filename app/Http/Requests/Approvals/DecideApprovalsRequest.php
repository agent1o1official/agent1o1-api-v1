<?php

declare(strict_types=1);

namespace App\Http\Requests\Approvals;

use App\Actions\Approvals\ResolveApprovals;
use App\Data\Approvals\ApprovalDecision;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Validate a batch of decisions, at most one hundred. */
final class DecideApprovalsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|In|string>>
     */
    public function rules(): array
    {
        return [
            'decisions' => ['required', 'array', 'min:1', 'max:'.ResolveApprovals::MAX],
            'decisions.*.id' => ['required', 'uuid', 'distinct'],
            'decisions.*.decision' => ['required', Rule::in(['approve', 'reject'])],
            'decisions.*.message' => ['nullable', 'string', 'max:1000'],
            'decisions.*.remember' => ['sometimes', 'boolean'],
            'decisions.*.stop' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get the decisions sent.
     *
     * @return list<ApprovalDecision>
     */
    public function decisions(): array
    {
        $decisions = [];

        foreach ($this->array('decisions') as $item) {
            $item = is_array($item) ? $item : [];
            $approved = ($item['decision'] ?? null) === 'approve';
            $message = trim(Cast::string($item['message'] ?? ''));

            $decisions[] = new ApprovalDecision(
                approvalId: Cast::string($item['id'] ?? ''),
                approved: $approved,
                note: $message === '' ? null : $message,
                remember: $approved && filter_var($item['remember'] ?? false, FILTER_VALIDATE_BOOLEAN),
                stop: ! $approved && filter_var($item['stop'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        }

        return $decisions;
    }
}
