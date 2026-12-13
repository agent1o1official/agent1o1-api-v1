<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Enums\Agents\EvalAssertionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate an eval case: the message, and at least one expectation of the answer. */
final class EvalCaseRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'input' => [$creating ? 'required' : 'sometimes', 'string', 'max:20000'],
            'assertions' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:20'],
            'assertions.*.type' => ['required', Rule::enum(EvalAssertionType::class)],
            'assertions.*.value' => ['required', 'string', 'max:5000'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
