<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Admin\TaskCadence;
use App\Models\Admin\OperationsTask;
use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Validation\Rule;
use Override;

/** Validate a recurring operations task. */
final class OperationsTaskRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $required = $this->route('task') instanceof OperationsTask ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'cadence' => [$required, Rule::enum(TaskCadence::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'enabled' => ['sometimes', 'boolean'],
            'check' => ['sometimes', 'nullable', Rule::in(OperationsBoard::CHECKS)],
            'target' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
