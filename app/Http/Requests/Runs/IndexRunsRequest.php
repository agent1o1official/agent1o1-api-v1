<?php

declare(strict_types=1);

namespace App\Http\Requests\Runs;

use App\Enums\Runs\RunStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;

/** Validate the filters of the run list. */
final class IndexRunsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|In|string>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(RunStatus::class)],
            'workflow_id' => ['nullable', 'uuid'],
            'agent_id' => ['nullable', 'uuid'],
            'runnable_type' => ['nullable', Rule::in(['workflow', 'agent_conversation', 'orb_task'])],
            'trigger_type' => ['nullable', 'string', 'max:255'],
            'exclude_trigger_type' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
