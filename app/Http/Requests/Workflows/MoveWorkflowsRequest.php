<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\FolderType;
use App\Rules\Workflows\WorkspaceFolder;
use Illuminate\Foundation\Http\FormRequest;

/** Validate moving workflows into a folder, or out of every folder. */
final class MoveWorkflowsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'workflow_ids' => ['required', 'array', 'min:1', 'max:500'],
            'workflow_ids.*' => ['uuid'],
            'folder_id' => ['nullable', 'uuid', WorkspaceFolder::of($this->route('workspace'), FolderType::Workflow)],
        ];
    }
}
