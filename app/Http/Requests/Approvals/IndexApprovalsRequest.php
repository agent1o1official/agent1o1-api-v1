<?php

declare(strict_types=1);

namespace App\Http\Requests\Approvals;

use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate the filters of the approval list. */
final class IndexApprovalsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ApprovalStatus::class)],
            'source' => ['nullable', Rule::enum(ApprovalSource::class)],
            'run_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
